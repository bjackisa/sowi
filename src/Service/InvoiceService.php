<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;
use Sowi\Support\Ids;

/** Care invoices, created from a booking quote and paid by card or manually. */
final class InvoiceService
{
    public static function create(array $user, array $booking, array $quote): array
    {
        $app = App::instance();
        $ref = Ids::ref('INV', 'invoices');
        $id = Ids::uuid();
        $app->run(
            'INSERT INTO invoices (id, ref, user_id, booking_id, quote_id, status, line_items, subtotal_cents, tax_cents, total_cents, currency, due_date, issued_at, notes)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW(),?)',
            [$id, $ref, $user['id'], $booking['id'], $quote['id'] ?? null, 'sent',
             json_encode($quote['line_items'], JSON_UNESCAPED_SLASHES), (int) $quote['subtotal_cents'],
             (int) $quote['tax_cents'], (int) $quote['total_cents'], 'USD', $booking['start_date'] ?? date('Y-m-d'),
             'Care services for ' . $booking['service_name'] . ' (' . $booking['ref'] . ').']
        );
        $invoice = self::get($id);
        EventService::emit('invoice.created', 'invoice', $id, ['invoice_ref' => $ref, 'total_cents' => (int) $quote['total_cents']]);
        SettlementService::intent($invoice);
        DocumentService::ensureInvoice($invoice);
        NotificationService::invoiceIssued($invoice);
        return $invoice;
    }

    public static function get(string $id): ?array
    {
        $row = App::instance()->one('SELECT * FROM invoices WHERE id = ?', [$id]);
        return $row ? self::present($row) : null;
    }

    public static function byRef(string $ref): ?array
    {
        $row = App::instance()->one('SELECT * FROM invoices WHERE ref = ?', [$ref]);
        return $row ? self::present($row) : null;
    }

    /** @return array<int,array<string,mixed>> */
    public static function forUser(string $userId): array
    {
        return array_map([self::class, 'present'], App::instance()->all('SELECT * FROM invoices WHERE user_id = ? ORDER BY created_at DESC', [$userId]));
    }

    /** @return array<int,array<string,mixed>> */
    public static function all(int $limit = 200): array
    {
        return array_map([self::class, 'present'], App::instance()->all('SELECT * FROM invoices ORDER BY created_at DESC LIMIT ' . max(1, min(1000, $limit))));
    }

    public static function present(array $invoice): array
    {
        $invoice['line_items'] = is_string($invoice['line_items'] ?? null) ? (json_decode($invoice['line_items'], true) ?: []) : ($invoice['line_items'] ?? []);
        foreach (['subtotal_cents', 'tax_cents', 'total_cents', 'amount_paid_cents'] as $k) {
            $invoice[$k] = (int) $invoice[$k];
        }
        $invoice['balance_cents'] = max(0, $invoice['total_cents'] - $invoice['amount_paid_cents']);
        $invoice['is_paid'] = $invoice['status'] === 'paid';
        return $invoice;
    }

    /** Amount collectable now: the booking deposit, or the remaining balance. */
    public static function dueNow(array $invoice): int
    {
        $total = (int) $invoice['total_cents'];
        $paid = (int) $invoice['amount_paid_cents'];
        $balance = max(0, $total - $paid);
        if (!empty($invoice['booking_id'])) {
            $booking = BookingService::get((string) $invoice['booking_id']);
            $deposit = (int) ($booking['deposit_cents'] ?? 0);
            if ($deposit > 0 && $deposit < $total && $paid < $deposit) {
                return min($balance, $deposit - $paid);
            }
        }
        return $balance;
    }

    public static function void(string $id): void
    {
        App::instance()->run("UPDATE invoices SET status = 'void' WHERE id = ? AND status <> 'paid'", [$id]);
    }
}
