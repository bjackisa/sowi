<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;

/**
 * Commission hand-off to lic.jackisa.com.
 *
 * SOWI never calculates or stores the commission. Each collected payment is
 * accrued at the hub, which snapshots the merchant rate configured in Jackisa
 * Office, keeps the commission and reports it there. Stripe settles the card
 * funds directly, so the hub records the accrual without a JPesa payout.
 */
final class SettlementService
{
    public static function enabled(): bool
    {
        return HubClient::settlementEnabled();
    }

    public static function accrue(array $invoice, array $payment): void
    {
        if (!self::enabled()) {
            return;
        }
        $payload = self::accruePayload($invoice, $payment);
        $res = HubClient::settlement('accrue', $payload);
        if (!$res['ok']) {
            self::queue((string) $invoice['id'], (string) $payment['id'], 'accrue', $payload, (string) ($res['error'] ?? 'hub request failed'));
        }
    }

    public static function syncPending(): array
    {
        if (!self::enabled()) {
            return ['skipped' => 'hub settlement disabled'];
        }
        $app = App::instance();
        $rows = $app->all("SELECT * FROM settlement_queue WHERE status IN ('pending','failed') AND attempts < 20 ORDER BY updated_at ASC LIMIT 100");
        $summary = ['checked' => count($rows), 'sent' => 0, 'failed' => 0];
        foreach ($rows as $row) {
            $payload = json_decode((string) $row['payload'], true);
            if (!is_array($payload)) {
                $app->run("UPDATE settlement_queue SET status='failed', attempts=attempts+1, last_error='invalid payload' WHERE id=?", [$row['id']]);
                $summary['failed']++;
                continue;
            }
            $res = HubClient::settlement((string) $row['event'], $payload);
            if ($res['ok']) {
                $app->run("UPDATE settlement_queue SET status='sent', attempts=attempts+1, last_error=NULL WHERE id=?", [$row['id']]);
                $summary['sent']++;
            } else {
                $app->run("UPDATE settlement_queue SET status='failed', attempts=attempts+1, last_error=? WHERE id=?", [mb_substr((string) ($res['error'] ?? 'hub request failed'), 0, 500), $row['id']]);
                $summary['failed']++;
            }
        }
        return $summary;
    }

    /**
     * One accrual per collected payment. Deposits and balances are separate
     * collections, so the order reference is the invoice plus the payment.
     *
     * @return array<string,mixed>
     */
    private static function accruePayload(array $invoice, array $payment): array
    {
        $amount = (int) $payment['amount_cents'];
        $total = max(1, (int) $invoice['total_cents']);
        $taxShare = (int) round((int) $invoice['tax_cents'] * $amount / $total);
        $collected = max(0, $amount - (int) $payment['fee_cents']);
        $paymentRef = preg_replace('/[^A-Za-z0-9]+/', '', (string) ($payment['merchant_ref'] ?? $payment['id']));
        $orderRef = (string) $invoice['ref'] . '-' . substr((string) $paymentRef, -8);

        return [
            'order_ref' => $orderRef,
            'tx' => (string) ($payment['provider_id'] ?: $payment['merchant_ref']),
            'jpesa_tid' => '',
            'provider' => (string) $payment['provider'],
            'gross_amount' => round($amount / 100, 2),
            'collected_amount' => round($collected / 100, 2),
            'tax_total' => round($taxShare / 100, 2),
            'delivery_net' => 0,
            'other_costs_net' => 0,
            'mm_fee' => 0,
            'metadata' => [
                'invoice_id' => $invoice['id'],
                'invoice_ref' => $invoice['ref'],
                'payment_id' => $payment['id'],
                'processor' => $payment['provider'],
                'processor_fee_cents' => (int) $payment['fee_cents'],
            ],
        ];
    }

    private static function queue(string $invoiceId, ?string $paymentId, string $event, array $payload, string $error): void
    {
        App::instance()->run(
            "INSERT INTO settlement_queue (invoice_id, payment_id, event, payload, status, attempts, last_error)
             VALUES (?,?,?,?, 'pending', 0, ?)
             ON DUPLICATE KEY UPDATE payload = IF(status='sent', payload, VALUES(payload)),
               payment_id = IF(status='sent', payment_id, VALUES(payment_id)),
               status = IF(status='sent', status, 'pending'),
               last_error = IF(status='sent', last_error, VALUES(last_error)), updated_at = NOW()",
            [$invoiceId, $paymentId, $event, json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), mb_substr($error, 0, 500)]
        );
    }
}
