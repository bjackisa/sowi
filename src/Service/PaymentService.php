<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;
use Sowi\Support\Ids;

/**
 * Stripe payments (hosted Checkout in test or live mode) plus a local demo
 * checkout so the system can be exercised without a Stripe account. Every
 * successful payment is finalised exactly once: invoice balance, double-entry
 * ledger, 2.5% Jackisa commission, receipt document and notifications.
 */
final class PaymentService
{
    /** @return array<string,mixed> */
    public static function invoice(string $ref): ?array
    {
        return App::instance()->one('SELECT * FROM invoices WHERE ref = ?', [$ref]);
    }

    /**
     * How the customer should pay this invoice now.
     * @return array{mode:string,url?:string,error?:string}
     */
    public static function begin(array $invoice, int $amountCents, ?string $email = null): array
    {
        if ($amountCents <= 0 || (int) $invoice['total_cents'] <= 0) {
            return ['mode' => 'none'];
        }
        if (StripeGateway::demo()) {
            return ['mode' => 'demo'];
        }
        if (!StripeGateway::configured()) {
            return ['mode' => 'error', 'error' => 'Card payments are not configured yet.'];
        }
        $success = absolute_url('/pay/' . $invoice['ref'] . '?status=success&session_id={CHECKOUT_SESSION_ID}');
        $cancel = absolute_url('/pay/' . $invoice['ref'] . '?status=cancelled');
        $res = StripeGateway::createCheckoutSession($invoice, $success, $cancel, $email);
        if (!$res['ok']) {
            return ['mode' => 'error', 'error' => (string) $res['error']];
        }
        return ['mode' => 'stripe', 'url' => (string) $res['url']];
    }

    /** Complete a demo payment (no Stripe call). */
    public static function simulate(array $invoice, int $amountCents, string $label = 'Demo card'): array
    {
        $app = App::instance();
        $balance = max(0, (int) $invoice['total_cents'] - (int) $invoice['amount_paid_cents']);
        if ($balance <= 0) {
            throw new \RuntimeException('Nothing is due on this invoice.');
        }
        $amount = max(0, min($amountCents, $balance));
        $fee = StripeGateway::fee($amount);
        $payment = [
            'id' => Ids::uuid(),
            'invoice_id' => $invoice['id'],
            'booking_id' => $invoice['booking_id'] ?? null,
            'user_id' => $invoice['user_id'],
            'provider' => 'demo',
            'mode' => StripeGateway::mode(),
            'merchant_ref' => self::merchantRef($invoice['ref']),
            'provider_id' => 'demo_' . bin2hex(random_bytes(8)),
            'amount_cents' => $amount,
            'fee_cents' => $fee,
            'net_cents' => $amount - $fee,
            'currency' => 'USD',
            'status' => 'succeeded',
            'method_label' => $label,
        ];
        self::insert($payment, ['demo' => true]);
        self::finalize($invoice, $payment);
        return self::find($payment['id']);
    }

    /** Create a Stripe payment from a completed Checkout Session. */
    public static function confirmStripeSession(string $sessionId): ?array
    {
        $res = StripeGateway::retrieveCheckoutSession($sessionId);
        if (!$res['ok']) {
            return null;
        }
        $session = $res['data'];
        $invoiceRef = (string) ($session['metadata']['invoice_ref'] ?? '');
        $invoice = $invoiceRef !== '' ? self::invoice($invoiceRef) : null;
        if (!$invoice || ($session['payment_status'] ?? '') !== 'paid') {
            return null;
        }
        $providerId = (string) ($session['payment_intent'] ?? $session['id']);
        if ($existing = App::instance()->one('SELECT * FROM payments WHERE provider_id = ?', [$providerId])) {
            return $existing;
        }
        $amount = (int) ($session['amount_total'] ?? $invoice['total_cents']);
        $fee = StripeGateway::fee($amount);
        $payment = [
            'id' => Ids::uuid(),
            'invoice_id' => $invoice['id'],
            'booking_id' => $invoice['booking_id'] ?? null,
            'user_id' => $invoice['user_id'],
            'provider' => 'stripe',
            'mode' => StripeGateway::mode(),
            'merchant_ref' => self::merchantRef($invoice['ref']),
            'provider_id' => $providerId,
            'amount_cents' => $amount,
            'fee_cents' => $fee,
            'net_cents' => $amount - $fee,
            'currency' => 'USD',
            'status' => 'succeeded',
            'method_label' => 'Card',
        ];
        self::insert($payment, ['session' => $session]);
        self::finalize($invoice, $payment);
        return self::find($payment['id']);
    }

    /** Record a cash, cheque or bank transfer collected by staff. */
    public static function markManual(array $invoice, string $method, ?int $amountCents = null, ?string $note = null): array
    {
        $method = in_array($method, ['cash', 'check', 'bank'], true) ? $method : 'cash';
        $amount = $amountCents ?? ((int) $invoice['total_cents'] - (int) $invoice['amount_paid_cents']);
        $amount = max(0, min($amount, (int) $invoice['total_cents'] - (int) $invoice['amount_paid_cents']));
        $payment = [
            'id' => Ids::uuid(),
            'invoice_id' => $invoice['id'],
            'booking_id' => $invoice['booking_id'] ?? null,
            'user_id' => $invoice['user_id'],
            'provider' => $method,
            'mode' => 'live',
            'merchant_ref' => self::merchantRef($invoice['ref']),
            'provider_id' => 'manual_' . bin2hex(random_bytes(6)),
            'amount_cents' => $amount,
            'fee_cents' => 0,
            'net_cents' => $amount,
            'currency' => 'USD',
            'status' => 'succeeded',
            'method_label' => ucfirst($method),
        ];
        self::insert($payment, ['note' => $note]);
        self::finalize($invoice, $payment);
        return self::find($payment['id']);
    }

    public static function refund(array $payment, ?int $amountCents = null): bool
    {
        $app = App::instance();
        $amount = $amountCents ?? (int) $payment['amount_cents'];
        if ($payment['provider'] === 'stripe' && $payment['provider_id'] && !StripeGateway::demo()) {
            $res = StripeGateway::createRefund((string) $payment['provider_id'], $amount);
            if (!$res['ok']) {
                return false;
            }
        }
        $app->run("UPDATE payments SET status = 'refunded' WHERE id = ?", [$payment['id']]);
        $invoice = App::instance()->one('SELECT * FROM invoices WHERE id = ?', [$payment['invoice_id']]);
        if ($invoice) {
            LedgerService::recordRefund($invoice, $amount, 'Refund ' . $invoice['ref']);
            $app->run("UPDATE invoices SET status = 'refunded' WHERE id = ?", [$invoice['id']]);
        }
        return true;
    }

    private static function insert(array $p, array $raw = []): void
    {
        App::instance()->run(
            'INSERT INTO payments (id, invoice_id, booking_id, user_id, provider, mode, merchant_ref, provider_id, amount_cents, fee_cents, net_cents, currency, status, method_label, raw, paid_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, NOW())',
            [$p['id'], $p['invoice_id'], $p['booking_id'], $p['user_id'], $p['provider'], $p['mode'], $p['merchant_ref'],
             $p['provider_id'], $p['amount_cents'], $p['fee_cents'], $p['net_cents'], $p['currency'], $p['status'],
             $p['method_label'], json_encode($raw, JSON_UNESCAPED_SLASHES)]
        );
    }

    public static function find(string $id): ?array
    {
        return App::instance()->one('SELECT * FROM payments WHERE id = ?', [$id]);
    }

    /**
     * Apply a succeeded payment: invoice balance, ledger, commission, receipt.
     * Idempotent per payment id.
     */
    public static function finalize(array $invoice, array $payment): void
    {
        $app = App::instance();
        $already = $app->value("SELECT 1 FROM ledger_entries WHERE ref_type = 'payment' AND ref_id = ? LIMIT 1", [$payment['id']]);
        if ($already) {
            return;
        }
        $amount = (int) $payment['amount_cents'];
        $total = max(1, (int) $invoice['total_cents']);
        $taxShare = (int) round((int) $invoice['tax_cents'] * $amount / $total);
        $subtotalShare = max(0, $amount - $taxShare);
        $fee = (int) $payment['fee_cents'];
        $netBase = max(0, $amount - $taxShare);
        $commission = (int) round($netBase * SettlementService::bps() / 10000);

        $app->transaction(function () use ($app, $invoice, $payment, $amount, $taxShare, $subtotalShare, $netBase, $commission): void {
            $locked = $app->one('SELECT amount_paid_cents FROM invoices WHERE id = ? FOR UPDATE', [$invoice['id']]);
            $paid = (int) ($locked['amount_paid_cents'] ?? 0) + $amount;
            $status = $paid >= (int) $invoice['total_cents'] ? 'paid' : 'partial';
            $app->run(
                'UPDATE invoices SET amount_paid_cents = ?, status = ?, paid_at = ' . ($status === 'paid' ? 'NOW()' : 'paid_at') . ' WHERE id = ?',
                [$paid, $status, $invoice['id']]
            );
            $basis = $invoice;
            $basis['subtotal_cents'] = $subtotalShare;
            $basis['tax_cents'] = $taxShare;
            LedgerService::recordSale($basis, $payment, $commission);
            $basis['total_cents'] = $amount;
            SettlementService::accrue($basis, $payment, [
                'net_base' => $netBase, 'commission' => $commission,
                'merchant_net' => max(0, $netBase - $fee - $commission), 'bps' => SettlementService::bps(),
            ]);
            EventService::emit('payment.paid', 'payment', (string) $payment['id'], [
                'invoice_ref' => $invoice['ref'], 'amount_cents' => $amount, 'provider' => $payment['provider'],
            ]);
            EventService::emit($status === 'paid' ? 'invoice.paid' : 'invoice.partial', 'invoice', (string) $invoice['id'], [
                'invoice_ref' => $invoice['ref'], 'amount_paid_cents' => $paid,
            ]);
        });

        $fresh = $app->one('SELECT * FROM invoices WHERE id = ?', [$invoice['id']]) ?? $invoice;
        $payment = self::find((string) $payment['id']) ?? $payment;
        if ($fresh['booking_id']) {
            BookingService::markPaid((string) $fresh['booking_id'], $fresh);
        }
        NotificationService::paymentReceived($fresh, $payment);
        try {
            DocumentService::receipt($fresh, $payment);
        } catch (\Throwable $e) {
            $app->log('error', 'receipt generation failed', ['error' => $e->getMessage()]);
        }
    }

    private static function merchantRef(string $invoiceRef): string
    {
        return 'SOWI-' . preg_replace('/[^A-Z0-9]/', '', strtoupper($invoiceRef)) . '-' . strtoupper(bin2hex(random_bytes(3)));
    }
}
