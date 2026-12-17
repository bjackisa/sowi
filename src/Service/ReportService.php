<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;

/** Back-office reporting: revenue, bookings, mix and tax. */
final class ReportService
{
    /** @return array<string,mixed> */
    public static function dashboard(?string $from = null, ?string $to = null): array
    {
        $app = App::instance();
        $from = $from ?: date('Y-m-01');
        $to = $to ?: date('Y-m-d');
        $paid = "SELECT COALESCE(SUM(amount_cents),0) FROM payments WHERE status = 'succeeded' AND DATE(paid_at) BETWEEN ? AND ?";
        $revenue = (int) $app->value($paid, [$from, $to]);
        $fees = (int) $app->value("SELECT COALESCE(SUM(fee_cents),0) FROM payments WHERE status = 'succeeded' AND DATE(paid_at) BETWEEN ? AND ?", [$from, $to]);
        $commission = (int) $app->value("SELECT COALESCE(SUM(commission_cents),0) FROM settlements WHERE DATE(created_at) BETWEEN ? AND ?", [$from, $to]);

        $series = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = date('Y-m', strtotime("-$i months"));
            $val = (int) $app->value(
                "SELECT COALESCE(SUM(amount_cents),0) FROM payments WHERE status = 'succeeded' AND DATE_FORMAT(paid_at,'%Y-%m') = ?",
                [$m]
            );
            $series[] = ['month' => $m, 'label' => date('M', strtotime($m . '-01')), 'revenue_cents' => $val];
        }

        return [
            'range' => ['from' => $from, 'to' => $to],
            'revenue_cents' => $revenue,
            'fees_cents' => $fees,
            'commission_cents' => $commission,
            'bookings_total' => (int) $app->value('SELECT COUNT(*) FROM bookings'),
            'bookings_open' => (int) $app->value("SELECT COUNT(*) FROM bookings WHERE status IN ('requested','assessment','quoted','scheduled','in_progress')"),
            'bookings_today' => (int) $app->value('SELECT COUNT(*) FROM bookings WHERE start_date = CURDATE()'),
            'clients_total' => (int) $app->value('SELECT COUNT(*) FROM users'),
            'clients_new' => (int) $app->value('SELECT COUNT(*) FROM users WHERE DATE(created_at) BETWEEN ? AND ?', [$from, $to]),
            'quotes_open' => (int) $app->value("SELECT COUNT(*) FROM quotes WHERE status = 'sent'"),
            'invoices_outstanding' => (int) $app->value("SELECT COALESCE(SUM(total_cents - amount_paid_cents),0) FROM invoices WHERE status IN ('sent','partial')"),
            'series' => $series,
            'service_mix' => $app->all("SELECT service_name AS label, COUNT(*) AS count FROM bookings GROUP BY service_name ORDER BY count DESC LIMIT 8"),
            'county_mix' => $app->all("SELECT COALESCE(NULLIF(county,''),'Unassigned') AS label, COUNT(*) AS count FROM bookings GROUP BY county ORDER BY count DESC"),
            'status_counts' => $app->all('SELECT status AS label, COUNT(*) AS count FROM bookings GROUP BY status ORDER BY count DESC'),
            'upcoming' => array_map([BookingService::class, 'present'], $app->all(
                "SELECT b.*, u.full_name AS contact_name FROM bookings b JOIN users u ON u.id = b.user_id
                 WHERE b.start_date >= CURDATE() AND b.status IN ('scheduled','in_progress') ORDER BY b.start_date ASC LIMIT 8"
            )),
            'recent_bookings' => array_slice(BookingService::all(null, 6), 0, 6),
        ];
    }

    /** @return array<string,mixed> */
    public static function taxReport(string $from, string $to): array
    {
        $app = App::instance();
        $rows = $app->all(
            "SELECT i.ref, i.created_at, i.subtotal_cents, i.tax_cents, i.total_cents, i.status, u.full_name AS client, b.county
             FROM invoices i LEFT JOIN users u ON u.id = i.user_id LEFT JOIN bookings b ON b.id = i.booking_id
             WHERE DATE(i.created_at) BETWEEN ? AND ? ORDER BY i.created_at DESC",
            [$from, $to]
        );
        $tax = 0;
        $taxable = 0;
        foreach ($rows as $r) {
            $tax += (int) $r['tax_cents'];
            if ((int) $r['tax_cents'] > 0) {
                $taxable += (int) $r['subtotal_cents'];
            }
        }
        return [
            'range' => ['from' => $from, 'to' => $to],
            'tax_collected_cents' => $tax,
            'taxable_sales_cents' => $taxable,
            'exempt_note' => 'California home care services are exempt from sales tax. Tax is charged only on taxable goods such as supplies.',
            'rates' => $app->all('SELECT code, name, county, rate_bps, applies_to, is_exempt FROM tax_rates ORDER BY county'),
            'invoices' => $rows,
        ];
    }
}
