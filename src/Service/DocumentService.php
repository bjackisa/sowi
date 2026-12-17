<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;
use Sowi\Support\Ids;

/**
 * Branded documents: invoices, receipts, care plans and statements. Each is
 * rendered as print-ready HTML with the SOWI logo embedded, converted to a PDF
 * on the Jackisa hub and stored, then delivered over WhatsApp or email with the
 * PDF attached. If the hub is offline the HTML is still served and printable.
 */
final class DocumentService
{
    private static ?string $logo = null;

    /** @return array<string,mixed> */
    public static function invoice(array $invoice, ?array $user = null): array
    {
        $user = $user ?? UserService::find((string) $invoice['user_id']) ?? [];
        $rows = '';
        foreach ($invoice['line_items'] as $line) {
            $rows .= '<tr><td style="padding:10px 0;border-bottom:1px solid #eee6e1">' . e($line['label']) . '</td>'
                . '<td style="padding:10px 0;border-bottom:1px solid #eee6e1;text-align:right;white-space:nowrap">' . e(self::qty((float) $line['qty'])) . '</td>'
                . '<td style="padding:10px 0;border-bottom:1px solid #eee6e1;text-align:right;white-space:nowrap">' . e(money($line['amount_cents'])) . '</td></tr>';
        }
        $taxRate = number_format(((int) ($invoice['tax_cents'] ?? 0) > 0 ? 0 : 0), 2);
        $taxLabel = 'Sales tax' . ((int) $invoice['tax_cents'] === 0 ? ' (services exempt)' : '');
        $body = '<div style="display:flex;justify-content:space-between;gap:20px;margin-bottom:26px">'
            . '<div><div style="font-family:ui-monospace,monospace;font-size:11px;letter-spacing:.16em;color:#8a8494">BILLED TO</div>'
            . '<div style="font-size:15px;font-weight:600;margin-top:6px">' . e($user['full_name'] ?? '') . '</div>'
            . '<div style="font-size:13px;color:#5d5668">' . e($user['email'] ?? '') . ($user['phone'] ? '<br>' . e(PhoneService::pretty($user['phone'])) : '') . '</div></div>'
            . '<div style="text-align:right"><div style="font-family:ui-monospace,monospace;font-size:11px;letter-spacing:.16em;color:#8a8494">INVOICE</div>'
            . '<div style="font-size:22px;font-weight:700;color:#b20000">' . e($invoice['ref']) . '</div>'
            . '<div style="font-size:12px;color:#5d5668">Issued ' . e(date('M j, Y', strtotime((string) ($invoice['issued_at'] ?: $invoice['created_at'])))) . '</div>'
            . '<div style="font-size:12px;color:#5d5668">Due ' . e(date('M j, Y', strtotime((string) ($invoice['due_date'] ?: $invoice['created_at'])))) . '</div></div></div>'
            . '<table style="width:100%;border-collapse:collapse;font-size:14px;color:#1a1520"><thead><tr>'
            . '<th style="text-align:left;padding:0 0 8px;font-size:11px;letter-spacing:.12em;color:#8a8494;font-weight:600">DESCRIPTION</th>'
            . '<th style="text-align:right;padding:0 0 8px;font-size:11px;letter-spacing:.12em;color:#8a8494;font-weight:600">QTY</th>'
            . '<th style="text-align:right;padding:0 0 8px;font-size:11px;letter-spacing:.12em;color:#8a8494;font-weight:600">AMOUNT</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>'
            . '<table style="width:100%;border-collapse:collapse;font-size:14px;margin-top:14px">'
            . '<tr><td style="padding:5px 0;color:#5d5668">Subtotal</td><td style="padding:5px 0;text-align:right">' . e(money($invoice['subtotal_cents'])) . '</td></tr>'
            . '<tr><td style="padding:5px 0;color:#5d5668">' . e($taxLabel) . '</td><td style="padding:5px 0;text-align:right">' . e(money($invoice['tax_cents'])) . '</td></tr>'
            . '<tr><td style="padding:12px 0 0;font-weight:700;border-top:2px solid #1a1520">Total</td><td style="padding:12px 0 0;text-align:right;font-weight:700;border-top:2px solid #1a1520">' . e(money($invoice['total_cents'])) . '</td></tr>'
            . '<tr><td style="padding:5px 0;color:#5d5668">Paid</td><td style="padding:5px 0;text-align:right;color:#1f7a4d">' . e(money($invoice['amount_paid_cents'])) . '</td></tr>'
            . '<tr><td style="padding:5px 0;font-weight:600">Balance due</td><td style="padding:5px 0;text-align:right;font-weight:600">' . e(money(max(0, (int) $invoice['total_cents'] - (int) $invoice['amount_paid_cents']))) . '</td></tr></table>'
            . '<p style="font-size:12px;color:#8a8494;margin:22px 0 0">' . e((string) ($invoice['notes'] ?? '')) . '</p>';
        $html = self::shell('Invoice', $body);
        return self::store('invoice', (string) $invoice['ref'], (string) $invoice['user_id'], $invoice['booking_id'] ?? null, (string) $invoice['id'], $html, 'SOWI-invoice-' . $invoice['ref'] . '.pdf');
    }

    /** @return array<string,mixed> */
    public static function receipt(array $invoice, array $payment): array
    {
        $user = UserService::find((string) $invoice['user_id']) ?? [];
        $balance = max(0, (int) $invoice['total_cents'] - (int) $invoice['amount_paid_cents']);
        $body = '<p style="font-size:15px;color:#4a4550">Payment received with thanks from <b>' . e($user['full_name'] ?? '') . '</b>.</p>'
            . '<table style="width:100%;border-collapse:collapse;font-size:14px;margin-top:10px">'
            . '<tr><td style="padding:6px 0;color:#5d5668">Receipt for</td><td style="padding:6px 0;text-align:right">Invoice ' . e($invoice['ref']) . '</td></tr>'
            . '<tr><td style="padding:6px 0;color:#5d5668">Date</td><td style="padding:6px 0;text-align:right">' . e(date('M j, Y g:i A', strtotime((string) ($payment['paid_at'] ?? $payment['created_at'] ?? 'now')) ?: time())) . '</td></tr>'
            . '<tr><td style="padding:6px 0;color:#5d5668">Method</td><td style="padding:6px 0;text-align:right">' . e((string) ($payment['method_label'] ?: ucfirst((string) $payment['provider']))) . '</td></tr>'
            . '<tr><td style="padding:14px 0 0;font-weight:700;border-top:2px solid #1a1520">Amount paid</td><td style="padding:14px 0 0;text-align:right;font-weight:700;border-top:2px solid #1a1520;color:#b20000">' . e(money($payment['amount_cents'])) . '</td></tr>'
            . '<tr><td style="padding:6px 0;color:#5d5668">Balance remaining</td><td style="padding:6px 0;text-align:right">' . e(money($balance)) . '</td></tr></table>';
        $html = self::shell('Payment receipt', $body);
        $receiptKey = (string) ($payment['merchant_ref'] ?? $payment['id'] ?? $payment['created_at'] ?? '');
        return self::store('receipt', (string) $invoice['ref'] . '-' . $receiptKey, (string) $invoice['user_id'], $invoice['booking_id'] ?? null, (string) $invoice['id'], $html, 'SOWI-receipt-' . $invoice['ref'] . '-' . preg_replace('/[^A-Za-z0-9]+/', '', $receiptKey) . '.pdf');
    }

    /** @return array<string,mixed> */
    public static function carePlan(array $booking): array
    {
        $user = UserService::find((string) $booking['user_id']) ?? [];
        $recipient = !empty($booking['care_recipient_id']) ? App::instance()->one('SELECT * FROM care_recipients WHERE id = ?', [$booking['care_recipient_id']]) : null;
        $rows = static function (array $pairs): string {
            $out = '';
            foreach ($pairs as $label => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $out .= '<tr><td style="padding:8px 0;color:#5d5668;width:38%">' . e($label) . '</td><td style="padding:8px 0">' . e((string) $value) . '</td></tr>';
            }
            return $out;
        };
        $schedule = ($booking['frequency'] ? PricingService::FREQUENCIES[$booking['frequency']] : '') . ' · '
            . self::qty((float) $booking['hours_per_visit']) . ' per visit · ' . (int) $booking['visits_per_week'] . ' visits a week';
        $body = '<table style="width:100%;border-collapse:collapse;font-size:14px">'
            . $rows([
                'Client' => $user['full_name'] ?? '',
                'Care recipient' => $recipient['full_name'] ?? ($user['full_name'] ?? ''),
                'Relationship' => $recipient['relationship'] ?? '',
                'Service' => $booking['service_name'],
                'Schedule' => $schedule,
                'Start' => !empty($booking['start_date']) ? date('l, j F Y', strtotime((string) $booking['start_date'])) . (!empty($booking['start_time']) ? ' at ' . date('g:i A', strtotime((string) $booking['start_time'])) : '') : '',
                'Address' => trim(($booking['address_line1'] ?? '') . ', ' . ($booking['city'] ?? '') . ', ' . ($booking['state'] ?? '') . ' ' . ($booking['zip'] ?? ''), ', '),
                'County' => $booking['county'] ?? '',
                'Mobility' => $recipient['mobility_notes'] ?? '',
                'Conditions' => $recipient['conditions_summary'] ?? '',
                'Allergies' => $recipient['allergies'] ?? '',
                'Physician' => trim(($recipient['physician_name'] ?? '') . ' ' . ($recipient['physician_phone'] ?? '')),
                'Care notes' => $booking['care_notes'] ?? '',
            ]) . '</table>';
        $html = self::shell('Care plan', $body);
        return self::store('care_plan', (string) $booking['ref'], (string) $booking['user_id'], (string) $booking['id'], null, $html, 'SOWI-care-plan-' . $booking['ref'] . '.pdf');
    }

    /** @return array<string,mixed> */
    public static function statement(array $user, array $invoices): array
    {
        $rows = '';
        $total = 0;
        $paid = 0;
        foreach ($invoices as $inv) {
            $total += (int) $inv['total_cents'];
            $paid += (int) $inv['amount_paid_cents'];
            $rows .= '<tr><td style="padding:9px 0;border-bottom:1px solid #eee6e1">' . e($inv['ref']) . '</td>'
                . '<td style="padding:9px 0;border-bottom:1px solid #eee6e1">' . e(date('M j, Y', strtotime((string) $inv['created_at']))) . '</td>'
                . '<td style="padding:9px 0;border-bottom:1px solid #eee6e1;text-align:right">' . e(money($inv['total_cents'])) . '</td>'
                . '<td style="padding:9px 0;border-bottom:1px solid #eee6e1;text-align:right">' . e(money($inv['amount_paid_cents'])) . '</td></tr>';
        }
        $body = '<p style="font-size:14px;color:#5d5668">Account statement for ' . e($user['full_name'] ?? '') . '.</p>'
            . '<table style="width:100%;border-collapse:collapse;font-size:13px;margin-top:8px"><thead><tr>'
            . '<th style="text-align:left;padding:0 0 8px;font-size:11px;letter-spacing:.12em;color:#8a8494">INVOICE</th>'
            . '<th style="text-align:left;padding:0 0 8px;font-size:11px;letter-spacing:.12em;color:#8a8494">DATE</th>'
            . '<th style="text-align:right;padding:0 0 8px;font-size:11px;letter-spacing:.12em;color:#8a8494">TOTAL</th>'
            . '<th style="text-align:right;padding:0 0 8px;font-size:11px;letter-spacing:.12em;color:#8a8494">PAID</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>'
            . '<table style="width:100%;font-size:14px;margin-top:14px"><tr><td style="padding:5px 0;color:#5d5668">Total billed</td><td style="text-align:right">' . e(money($total)) . '</td></tr>'
            . '<tr><td style="padding:5px 0;color:#5d5668">Total paid</td><td style="text-align:right">' . e(money($paid)) . '</td></tr>'
            . '<tr><td style="padding:10px 0 0;font-weight:700;border-top:2px solid #1a1520">Balance</td><td style="padding:10px 0 0;text-align:right;font-weight:700;border-top:2px solid #1a1520">' . e(money(max(0, $total - $paid))) . '</td></tr></table>';
        $html = self::shell('Account statement', $body);
        return self::store('statement', (string) $user['id'] . '-' . date('Ymd'), (string) $user['id'], null, null, $html, 'SOWI-statement-' . date('Ymd') . '.pdf');
    }

    /** @return array<string,mixed> */
    public static function store(string $type, string $baseRef, ?string $userId, ?string $bookingId, ?string $invoiceId, string $html, string $filename): array
    {
        $ref = $type . '-' . preg_replace('/[^A-Za-z0-9]+/', '', $baseRef);
        $existing = App::instance()->one('SELECT * FROM documents WHERE ref = ?', [$ref]);
        if ($existing) {
            return $existing;
        }
        $pdf = '';
        if (HubClient::enabled()) {
            $res = HubClient::pdf($html, ['filename' => $filename, 'subject' => 'SOWI Home Care ' . $type, 'channel' => 'none']);
            if ($res['ok'] && $res['base64']) {
                $pdf = (string) $res['base64'];
            }
        }
        $id = Ids::uuid();
        App::instance()->run(
            'INSERT INTO documents (id, ref, type, user_id, booking_id, invoice_id, filename, mime, bytes, html, pdf_base64, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
            [$id, $ref, $type, $userId, $bookingId, $invoiceId, $filename, 'application/pdf', $pdf !== '' ? (int) (strlen($pdf) * 0.75) : 0, $html, $pdf ?: null, 'generated']
        );
        return App::instance()->one('SELECT * FROM documents WHERE id = ?', [$id]) ?? [];
    }

    /** @return array<string,mixed>|null */
    /** Return the invoice PDF, generating it once if it is missing. */
    public static function ensureInvoice(array $invoice): array
    {
        $ref = 'invoice-' . preg_replace('/[^A-Za-z0-9]+/', '', (string) $invoice['ref']);
        return self::byRef($ref) ?? self::invoice($invoice);
    }

    public static function byRef(string $ref): ?array
    {
        return App::instance()->one('SELECT * FROM documents WHERE ref = ?', [$ref]);
    }

    /** @return array<int,array<string,mixed>> */
    public static function forUser(string $userId): array
    {
        return App::instance()->all('SELECT id, ref, type, filename, bytes, status, created_at FROM documents WHERE user_id = ? ORDER BY created_at DESC', [$userId]);
    }

    /** Deliver a stored document with its PDF attached. */
    public static function send(array $doc, string $channel, string $to): bool
    {
        $app = App::instance();
        $html = (string) ($doc['html'] ?? '');
        if (HubClient::enabled() && $html !== '') {
            $res = HubClient::pdf($html, [
                'filename' => (string) $doc['filename'],
                'subject' => 'SOWI Home Care ' . str_replace('_', ' ', (string) $doc['type']),
                'channel' => $channel,
                'to' => $to,
            ]);
            if ($res['ok']) {
                $app->run("UPDATE documents SET status = 'sent' WHERE id = ?", [$doc['id']]);
                return true;
            }
        }
        $link = absolute_url('/document/' . $doc['ref']);
        $body = 'Your SOWI Home Care ' . str_replace('_', ' ', (string) $doc['type']) . ' is ready: ' . $link;
        NotificationService::send($channel, $to, 'document', $body, 'SOWI Home Care ' . $doc['type'], $doc['user_id'] ?? null, $doc['booking_id'] ?? null);
        return true;
    }

    private static function shell(string $title, string $body): string
    {
        return '<!doctype html><html><head><meta charset="utf-8"><title>SOWI Home Care ' . e($title) . '</title></head>'
            . '<body style="margin:0;background:#faf6f3;font-family:Helvetica,Arial,sans-serif;color:#1a1520">'
            . '<div style="max-width:760px;margin:0 auto;background:#fff;padding:0 0 30px">'
            . '<div style="padding:26px 40px;border-bottom:3px solid #b20000;display:flex;justify-content:space-between;align-items:center">'
            . '<img src="' . e(self::logo()) . '" alt="SOWI Home Care" style="height:58px;width:auto">'
            . '<div style="text-align:right;font-size:11px;color:#8a8494;line-height:1.5">' . e(NotificationService::address()) . '<br>' . e(NotificationService::phone()) . '</div></div>'
            . '<div style="padding:30px 40px 0"><h1 style="font-family:Georgia,serif;font-weight:400;font-size:30px;margin:0 0 20px;color:#1a1520">' . e($title) . '</h1>'
            . $body . '</div>'
            . '<div style="margin:34px 40px 0;padding-top:16px;border-top:1px solid #eee6e1;font-size:11px;color:#8a8494;line-height:1.6">'
            . 'SOWI Home Care LLC · California Home Care Organization HCO# 014700268<br>'
            . 'Alameda and Contra Costa counties · ' . e(NotificationService::phone()) . ' · ' . e((string) Settings::get('business.email', '')) . '</div>'
            . '</div></body></html>';
    }

    private static function logo(): string
    {
        if (self::$logo !== null) {
            return self::$logo;
        }
        $path = App::root() . '/public_html/assets/img/brand/logo-full.png';
        if (is_file($path)) {
            self::$logo = 'data:image/png;base64,' . base64_encode((string) file_get_contents($path));
        } else {
            self::$logo = '';
        }
        return self::$logo;
    }

    private static function qty(float $qty): string
    {
        return rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.');
    }
}
