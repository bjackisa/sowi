<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;
use Sowi\Support\Ids;

/**
 * Branded documents rendered and stored on lic.jackisa.com. Each document is
 * sent to the hub as structured content, the hub renders it with the shared
 * Jackisa Office document frame in SOWI colours, stores the PDF under
 * documents/sowi and returns the public URL. The local row keeps the URL and
 * the payload so the same document can be re-sent later.
 */
final class DocumentService
{
    private static ?string $logo = null;

    /** @return array<string,mixed> */
    public static function invoice(array $invoice, ?array $user = null): array
    {
        $user = $user ?? UserService::find((string) $invoice['user_id']) ?? [];
        $booking = !empty($invoice['booking_id'])
            ? App::instance()->one('SELECT * FROM bookings WHERE id = ?', [$invoice['booking_id']])
            : null;
        $balance = max(0, (int) $invoice['total_cents'] - (int) $invoice['amount_paid_cents']);
        $status = (string) ($invoice['status'] ?? 'sent');

        $rows = [];
        foreach ((array) $invoice['line_items'] as $line) {
            $rows[] = [(string) $line['label'], self::qty((float) $line['qty']), money($line['amount_cents'])];
        }

        $payload = [
            'brand' => 'sowi',
            'title' => 'Invoice',
            'eyebrow' => 'Accounts receivable',
            'subtitle' => (string) $invoice['ref'] . ' / SOWI Home Care',
            'status' => self::statusLabel($status),
            'status_tone' => self::statusTone($status),
            'parties' => [
                ['label' => 'Billed to', 'lines' => self::clientLines($user)],
                ['label' => 'Care address', 'lines' => self::addressLines($booking)],
            ],
            'meta' => [
                ['Invoice no.', (string) $invoice['ref']],
                ['Issued', self::date((string) ($invoice['issued_at'] ?: $invoice['created_at']))],
                ['Due', self::date((string) ($invoice['due_date'] ?: $invoice['created_at']))],
                ['Service', (string) ($booking['service_name'] ?? 'Home care')],
                ['Booking', (string) ($booking['ref'] ?? '')],
                ['County', (string) ($booking['county'] ?? '')],
            ],
            'tables' => [[
                'title' => 'Charges',
                'columns' => [
                    ['label' => 'Description'],
                    ['label' => 'Qty', 'align' => 'right'],
                    ['label' => 'Amount', 'align' => 'right'],
                ],
                'rows' => $rows,
            ]],
            'totals' => [
                ['label' => 'Subtotal', 'value' => money($invoice['subtotal_cents'])],
                ['label' => (int) $invoice['tax_cents'] > 0 ? 'Sales tax' : 'Sales tax (services exempt)', 'value' => money($invoice['tax_cents'])],
                ['label' => 'Total', 'value' => money($invoice['total_cents']), 'strong' => true],
                ['label' => 'Paid', 'value' => money($invoice['amount_paid_cents'])],
                ['label' => 'Balance due', 'value' => money($balance)],
            ],
            'note' => str_starts_with(trim((string) ($invoice['notes'] ?? '')), 'Care services for ')
                ? ''
                : trim((string) ($invoice['notes'] ?? '')),
        ];

        return self::store('invoice', (string) $invoice['ref'], (string) $invoice['user_id'], $invoice['booking_id'] ?? null, (string) $invoice['id'], $payload, 'SOWI-invoice-' . $invoice['ref'] . '.pdf');
    }

    /** @return array<string,mixed> */
    public static function receipt(array $invoice, array $payment): array
    {
        $user = UserService::find((string) $invoice['user_id']) ?? [];
        $booking = !empty($invoice['booking_id'])
            ? App::instance()->one('SELECT * FROM bookings WHERE id = ?', [$invoice['booking_id']])
            : null;
        $balance = max(0, (int) $invoice['total_cents'] - (int) $invoice['amount_paid_cents']);
        $paidAt = (string) ($payment['paid_at'] ?? $payment['created_at'] ?? 'now');
        $method = (string) ($payment['method_label'] ?: ucfirst((string) $payment['provider']));

        $payload = [
            'brand' => 'sowi',
            'title' => 'Payment receipt',
            'eyebrow' => 'Accounts receivable',
            'subtitle' => (string) $invoice['ref'] . ' / SOWI Home Care',
            'status' => 'Paid',
            'status_tone' => 'pass',
            'parties' => [
                ['label' => 'Received from', 'lines' => self::clientLines($user)],
                ['label' => 'Payment', 'lines' => array_values(array_filter([
                    $method,
                    self::date($paidAt, 'M j, Y g:i A'),
                ]))],
            ],
            'meta' => [
                ['Invoice no.', (string) $invoice['ref']],
                ['Booking', (string) ($booking['ref'] ?? '')],
            ],
            'tables' => [[
                'title' => 'Settlement',
                'columns' => [
                    ['label' => 'Description'],
                    ['label' => 'Amount', 'align' => 'right'],
                ],
                'rows' => [['Care services, invoice ' . (string) $invoice['ref'], money($payment['amount_cents'])]],
            ]],
            'totals' => [
                ['label' => 'Amount paid', 'value' => money($payment['amount_cents']), 'strong' => true],
                ['label' => 'Balance remaining', 'value' => money($balance)],
            ],
            'note' => 'Thank you for choosing SOWI Home Care.',
        ];

        $receiptKey = (string) ($payment['merchant_ref'] ?? $payment['id'] ?? $payment['created_at'] ?? '');
        $receiptCode = strtoupper(substr(hash('sha256', $receiptKey), 0, 6));
        return self::store('receipt', (string) $invoice['ref'] . '-' . $receiptKey, (string) $invoice['user_id'], $invoice['booking_id'] ?? null, (string) $invoice['id'], $payload, 'SOWI-receipt-' . $invoice['ref'] . '-' . $receiptCode . '.pdf', 'receipt-' . $invoice['ref'] . '-' . $receiptCode);
    }

    /** @return array<string,mixed> */
    public static function carePlan(array $booking): array
    {
        $user = UserService::find((string) $booking['user_id']) ?? [];
        $recipient = !empty($booking['care_recipient_id'])
            ? App::instance()->one('SELECT * FROM care_recipients WHERE id = ?', [$booking['care_recipient_id']])
            : null;
        $schedule = ($booking['frequency'] ? PricingService::FREQUENCIES[$booking['frequency']] : '') . ', '
            . self::qty((float) $booking['hours_per_visit']) . ' hours per visit, ' . (int) $booking['visits_per_week'] . ' visits a week';

        $rows = [];
        foreach ([
            'Service' => (string) $booking['service_name'],
            'Schedule' => $schedule,
            'Start' => !empty($booking['start_date']) ? self::date((string) $booking['start_date'], 'l, F j, Y') . (!empty($booking['start_time']) ? ' at ' . self::date((string) $booking['start_time'], 'g:i A') : '') : '',
            'Address' => self::oneLine($booking),
            'County' => (string) ($booking['county'] ?? ''),
            'Mobility' => (string) ($recipient['mobility_notes'] ?? ''),
            'Conditions' => (string) ($recipient['conditions_summary'] ?? ''),
            'Allergies' => (string) ($recipient['allergies'] ?? ''),
            'Physician' => trim((string) ($recipient['physician_name'] ?? '') . ' ' . (string) ($recipient['physician_phone'] ?? '')),
        ] as $label => $value) {
            if (trim($value) !== '') {
                $rows[] = [$label, $value];
            }
        }

        $payload = [
            'brand' => 'sowi',
            'title' => 'Care plan',
            'eyebrow' => 'Care services',
            'subtitle' => (string) $booking['ref'] . ' / SOWI Home Care',
            'status' => 'Active',
            'status_tone' => 'pass',
            'parties' => [
                ['label' => 'Client', 'lines' => self::clientLines($user)],
                ['label' => 'Care recipient', 'lines' => array_values(array_filter([
                    (string) ($recipient['full_name'] ?? $user['full_name'] ?? ''),
                    (string) ($recipient['relationship'] ?? ''),
                ]))],
            ],
            'meta' => [
                ['Booking', (string) $booking['ref']],
            ],
            'tables' => [[
                'title' => 'Care details',
                'columns' => [['label' => 'Item'], ['label' => 'Detail']],
                'rows' => $rows,
            ]],
            'note' => trim((string) ($booking['care_notes'] ?? '')),
        ];

        return self::store('care_plan', (string) $booking['ref'], (string) $booking['user_id'], (string) $booking['id'], null, $payload, 'SOWI-care-plan-' . $booking['ref'] . '.pdf', 'care-plan-' . str_replace('-', '', (string) $booking['ref']));
    }

    /** @return array<string,mixed> */
    public static function statement(array $user, array $invoices): array
    {
        $rows = [];
        $total = 0;
        $paid = 0;
        foreach ($invoices as $inv) {
            $total += (int) $inv['total_cents'];
            $paid += (int) $inv['amount_paid_cents'];
            $rows[] = [
                (string) $inv['ref'],
                self::date((string) $inv['created_at']),
                money($inv['total_cents']),
                money($inv['amount_paid_cents']),
            ];
        }

        $payload = [
            'brand' => 'sowi',
            'title' => 'Account statement',
            'eyebrow' => 'Account',
            'subtitle' => self::date('now', 'M j, Y') . ' / SOWI Home Care',
            'status' => 'Statement',
            'status_tone' => 'neutral',
            'parties' => [
                ['label' => 'Prepared for', 'lines' => self::clientLines($user)],
            ],
            'meta' => [
                ['Statement date', self::date('now')],
                ['Invoices', (string) count($invoices)],
                ['Prepared by', 'SOWI Home Care LLC'],
            ],
            'tables' => [[
                'title' => 'Invoices',
                'columns' => [
                    ['label' => 'Invoice'],
                    ['label' => 'Date'],
                    ['label' => 'Total', 'align' => 'right'],
                    ['label' => 'Paid', 'align' => 'right'],
                ],
                'rows' => $rows,
            ]],
            'totals' => [
                ['label' => 'Total billed', 'value' => money($total)],
                ['label' => 'Total paid', 'value' => money($paid)],
                ['label' => 'Balance', 'value' => money(max(0, $total - $paid)), 'strong' => true],
            ],
            'note' => 'Please contact us with any questions about this statement.',
        ];

        return self::store('statement', (string) $user['id'] . '-' . date('Ymd'), (string) $user['id'], null, null, $payload, 'SOWI-statement-' . date('Ymd') . '.pdf', 'statement-' . date('Ymd') . '-' . strtoupper(substr(hash('sha256', (string) $user['id']), 0, 4)));
    }

    /**
     * Render and store a document on the hub, then register the local row.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public static function store(string $type, string $baseRef, ?string $userId, ?string $bookingId, ?string $invoiceId, array $payload, string $filename, ?string $displayRef = null): array
    {
        $app = App::instance();
        $ref = $type . '-' . preg_replace('/[^A-Za-z0-9]+/', '', $baseRef);
        $existing = $app->one('SELECT * FROM documents WHERE ref = ?', [$ref]);
        $hub = self::renderHub($type, $ref, $payload, $displayRef);

        if ($existing) {
            if (trim((string) ($existing['hub_url'] ?? '')) !== '') {
                return $existing;
            }
            if ($hub['hub_url'] === '') {
                return $existing;
            }
            $app->run(
                'UPDATE documents SET filename = ?, bytes = ?, html = ?, payload_json = ?, hub_id = ?, hub_url = ?, status = ? WHERE id = ?',
                [$filename, $hub['bytes'], self::fallbackHtml($payload), json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $hub['hub_id'] ?: null, $hub['hub_url'], 'generated', $existing['id']]
            );
            return $app->one('SELECT * FROM documents WHERE id = ?', [$existing['id']]) ?? $existing;
        }

        $id = Ids::uuid();
        $app->run(
            'INSERT INTO documents (id, ref, type, user_id, booking_id, invoice_id, filename, mime, bytes, html, pdf_base64, payload_json, hub_id, hub_url, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$id, $ref, $type, $userId, $bookingId, $invoiceId, $filename, 'application/pdf', $hub['bytes'], self::fallbackHtml($payload), null, json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $hub['hub_id'] ?: null, $hub['hub_url'] ?: null, 'generated']
        );
        return $app->one('SELECT * FROM documents WHERE id = ?', [$id]) ?? [];
    }

    /**
     * Re-render a legacy local document on the hub. Old rows created before the
     * hub pipeline have no hub_url and would otherwise keep serving locally.
     *
     * @param array<string,mixed> $doc
     * @return array<string,mixed>
     */
    public static function refresh(array $doc): array
    {
        if (trim((string) ($doc['hub_url'] ?? '')) !== '') {
            return $doc;
        }
        $type = (string) ($doc['type'] ?? '');
        $fresh = null;
        try {
            if ($type === 'invoice') {
                $invoice = !empty($doc['invoice_id']) ? InvoiceService::get((string) $doc['invoice_id']) : null;
                if ($invoice) {
                    $fresh = self::invoice($invoice);
                }
            } elseif ($type === 'receipt') {
                $invoice = !empty($doc['invoice_id']) ? InvoiceService::get((string) $doc['invoice_id']) : null;
                $payment = $invoice ? App::instance()->one(
                    "SELECT * FROM payments WHERE invoice_id = ? AND status = 'succeeded' ORDER BY paid_at DESC, created_at DESC LIMIT 1",
                    [$invoice['id']]
                ) : null;
                if ($invoice && $payment) {
                    $fresh = self::receipt($invoice, $payment);
                }
            } elseif ($type === 'care_plan') {
                $booking = !empty($doc['booking_id']) ? BookingService::get((string) $doc['booking_id']) : null;
                if ($booking) {
                    $fresh = self::carePlan($booking);
                }
            } elseif ($type === 'statement') {
                $user = !empty($doc['user_id']) ? UserService::find((string) $doc['user_id']) : null;
                if ($user) {
                    $fresh = self::statement($user, InvoiceService::forUser((string) $user['id']));
                }
            }
        } catch (\Throwable $e) {
            App::instance()->log('error', 'document refresh failed', ['ref' => $doc['ref'] ?? '', 'error' => $e->getMessage()]);
        }
        return $fresh ? self::adopt($doc, $fresh) : $doc;
    }

    /**
     * Old rows may use a different ref than the current generator. Keep the
     * original ref reachable by copying the hub result onto it.
     *
     * @param array<string,mixed> $doc
     * @param array<string,mixed> $fresh
     * @return array<string,mixed>
     */
    private static function adopt(array $doc, array $fresh): array
    {
        if (($fresh['ref'] ?? '') === ($doc['ref'] ?? '')) {
            return $fresh;
        }
        if (trim((string) ($fresh['hub_url'] ?? '')) === '') {
            return $doc;
        }
        App::instance()->run(
            'UPDATE documents SET filename = ?, bytes = ?, html = ?, payload_json = ?, hub_id = ?, hub_url = ?, status = ? WHERE id = ?',
            [$fresh['filename'], $fresh['bytes'], $fresh['html'], $fresh['payload_json'], $fresh['hub_id'], $fresh['hub_url'], $fresh['status'], $doc['id']]
        );
        return App::instance()->one('SELECT * FROM documents WHERE id = ?', [$doc['id']]) ?? $doc;
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{hub_id:string,hub_url:string,bytes:int}
     */
    private static function renderHub(string $type, string $ref, array $payload, ?string $displayRef = null): array
    {
        $hub = ['hub_id' => '', 'hub_url' => '', 'bytes' => 0];
        if (!HubClient::enabled()) {
            return $hub;
        }
        $res = HubClient::document($payload, [
            'subject' => 'SOWI Home Care ' . str_replace('_', ' ', $type),
            'document_id' => $displayRef ?? $ref,
            'dedupe_key' => 'sowi-doc-' . $ref,
            'html' => '<p>Your SOWI Home Care ' . e(str_replace('_', ' ', $type)) . ' is ready.</p>',
        ]);
        if ($res['ok']) {
            $hub['hub_id'] = (string) ($res['data']['document']['id'] ?? '');
            $hub['hub_url'] = (string) ($res['data']['document']['url'] ?? '');
            $hub['bytes'] = (int) ($res['data']['document']['bytes'] ?? 0);
        }
        return $hub;
    }

    /** Return the invoice PDF, generating or refreshing it on the hub. */
    public static function ensureInvoice(array $invoice): array
    {
        $ref = 'invoice-' . preg_replace('/[^A-Za-z0-9]+/', '', (string) $invoice['ref']);
        $doc = self::byRef($ref);
        if ($doc !== null && trim((string) ($doc['hub_url'] ?? '')) === '') {
            $doc = self::refresh($doc);
        }
        return $doc ?? self::invoice($invoice);
    }

    public static function byRef(string $ref): ?array
    {
        return App::instance()->one('SELECT * FROM documents WHERE ref = ?', [$ref]);
    }

    /** @return array<int,array<string,mixed>> */
    public static function forUser(string $userId): array
    {
        return App::instance()->all('SELECT id, ref, type, filename, bytes, hub_url, status, created_at FROM documents WHERE user_id = ? ORDER BY created_at DESC', [$userId]);
    }

    /** Deliver a stored document with its PDF attached. */
    public static function send(array $doc, string $channel, string $to): bool
    {
        $app = App::instance();
        $payload = json_decode((string) ($doc['payload_json'] ?? ''), true);
        if (HubClient::enabled() && is_array($payload)) {
            $opts = [
                'subject' => 'SOWI Home Care ' . str_replace('_', ' ', (string) $doc['type']),
                'document_id' => (string) $doc['ref'],
                'dedupe_key' => 'sowi-send-' . $doc['ref'] . '-' . $channel . '-' . sha1($to),
                'html' => '<p>Your SOWI Home Care ' . e(str_replace('_', ' ', (string) $doc['type'])) . ' is attached.</p>',
            ];
            if ($channel === 'email') {
                $opts['emails'] = [$to];
            } else {
                $opts['whatsapp'] = [$to];
            }
            $res = HubClient::document($payload, $opts);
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

    /** @param array<string,mixed> $p */
    private static function fallbackHtml(array $p): string
    {
        $title = e((string) ($p['title'] ?? 'Document'));
        $subtitle = e((string) ($p['subtitle'] ?? ''));
        $parties = '';
        foreach ((array) ($p['parties'] ?? []) as $party) {
            $lines = '';
            foreach ((array) ($party['lines'] ?? []) as $line) {
                if ((string) $line !== '') {
                    $lines .= '<div>' . e((string) $line) . '</div>';
                }
            }
            $parties .= '<div style="flex:1"><div style="font-size:11px;color:#6e6678;margin-bottom:4px">' . e((string) ($party['label'] ?? '')) . '</div><div style="font-size:14px">' . $lines . '</div></div>';
        }
        $meta = '';
        foreach ((array) ($p['meta'] ?? []) as $pair) {
            if (is_array($pair) && count($pair) >= 2 && (string) $pair[1] !== '') {
                $meta .= '<tr><td style="padding:4px 14px 4px 0;color:#6e6678">' . e((string) $pair[0]) . '</td><td style="padding:4px 0;font-weight:600">' . e((string) $pair[1]) . '</td></tr>';
            }
        }
        $tables = '';
        foreach ((array) ($p['tables'] ?? []) as $table) {
            $head = '';
            foreach ((array) ($table['columns'] ?? []) as $col) {
                $head .= '<th style="text-align:left;padding:7px 8px;border-bottom:2px solid #1a1520;font-size:11px;color:#6e6678">' . e((string) ($col['label'] ?? '')) . '</th>';
            }
            $body = '';
            foreach ((array) ($table['rows'] ?? []) as $row) {
                $body .= '<tr>';
                foreach ((array) $row as $cell) {
                    $body .= '<td style="padding:7px 8px;border-bottom:1px solid #eee6e1">' . e((string) $cell) . '</td>';
                }
                $body .= '</tr>';
            }
            $tables .= '<h3 style="font-family:Georgia,serif;color:#1a1520;margin:18px 0 8px">' . e((string) ($table['title'] ?? '')) . '</h3><table style="width:100%;border-collapse:collapse">' . ($head !== '' ? '<thead><tr>' . $head . '</tr></thead>' : '') . '<tbody>' . $body . '</tbody></table>';
        }
        $totals = '';
        foreach ((array) ($p['totals'] ?? []) as $total) {
            $strong = !empty($total['strong']);
            $totals .= '<tr><td style="padding:6px 0;color:' . ($strong ? '#1a1520' : '#6e6678') . ';font-weight:' . ($strong ? '700' : '400') . '">' . e((string) ($total['label'] ?? '')) . '</td><td style="padding:6px 0;text-align:right;font-weight:' . ($strong ? '700' : '400') . '">' . e((string) ($total['value'] ?? '')) . '</td></tr>';
        }
        $note = trim((string) ($p['note'] ?? ''));

        return '<!doctype html><html><head><meta charset="utf-8"><title>SOWI Home Care ' . $title . '</title></head>'
            . '<body style="margin:0;background:#fbf7f4;font-family:Helvetica,Arial,sans-serif;color:#1a1520">'
            . '<div style="max-width:760px;margin:0 auto;background:#fff;padding:0 0 30px">'
            . '<div style="padding:26px 40px;border-bottom:3px solid #b20000;display:flex;justify-content:space-between;align-items:center">'
            . '<img src="' . e(self::logo()) . '" alt="SOWI Home Care" style="height:58px;width:auto">'
            . '<div style="text-align:right;font-size:11px;color:#6e6678;line-height:1.5">' . e(NotificationService::address()) . '<br>' . e(NotificationService::phone()) . '</div></div>'
            . '<div style="padding:30px 40px 0"><div style="font-size:11px;letter-spacing:.16em;text-transform:uppercase;color:#b20000;font-weight:700">SOWI Home Care</div>'
            . '<h1 style="font-family:Georgia,serif;font-weight:400;font-size:30px;margin:4px 0 6px;color:#1a1520">' . $title . '</h1>'
            . '<p style="margin:0 0 18px;color:#6e6678">' . $subtitle . '</p>'
            . ($parties !== '' ? '<div style="display:flex;gap:24px;border-top:1px solid #eee6e1;border-bottom:1px solid #eee6e1;padding:14px 0">' . $parties . '</div>' : '')
            . ($meta !== '' ? '<table style="width:100%;border-collapse:collapse;font-size:13px;margin-top:14px">' . $meta . '</table>' : '')
            . $tables
            . ($totals !== '' ? '<table style="width:320px;margin:16px 0 0 auto;border-collapse:collapse;font-size:14px">' . $totals . '</table>' : '')
            . ($note !== '' ? '<p style="font-size:12px;color:#6e6678;margin:22px 0 0">' . e($note) . '</p>' : '')
            . '</div>'
            . '<div style="margin:34px 40px 0;padding-top:16px;border-top:1px solid #eee6e1;font-size:11px;color:#6e6678;line-height:1.6">'
            . 'SOWI Home Care LLC, California Home Care Organization HCO# 014700268<br>'
            . 'Alameda and Contra Costa counties, ' . e(NotificationService::phone()) . ', ' . e((string) Settings::get('business.email', '')) . '</div>'
            . '</div></body></html>';
    }

    /** @param array<string,mixed> $user @return array<int,string> */
    private static function clientLines(array $user): array
    {
        $lines = [(string) ($user['full_name'] ?? '')];
        if (!empty($user['email'])) {
            $lines[] = (string) $user['email'];
        }
        if (!empty($user['phone'])) {
            $lines[] = PhoneService::pretty((string) $user['phone']);
        }
        return array_values(array_filter($lines, static fn ($v) => trim((string) $v) !== ''));
    }

    /** @param array<string,mixed>|null $booking @return array<int,string> */
    private static function addressLines(?array $booking): array
    {
        if ($booking === null) {
            return [];
        }
        return array_values(array_filter([
            (string) ($booking['address_line1'] ?? ''),
            (string) ($booking['address_line2'] ?? ''),
            trim((string) ($booking['city'] ?? '') . ', ' . (string) ($booking['state'] ?? '') . ' ' . (string) ($booking['zip'] ?? ''), ', '),
        ], static fn ($v) => trim((string) $v) !== ''));
    }

    /** @param array<string,mixed> $booking */
    private static function oneLine(array $booking): string
    {
        return trim((string) ($booking['address_line1'] ?? '') . ', ' . (string) ($booking['city'] ?? '') . ', ' . (string) ($booking['state'] ?? '') . ' ' . (string) ($booking['zip'] ?? ''), ', ');
    }

    private static function statusLabel(string $status): string
    {
        return match ($status) {
            'paid' => 'Paid',
            'partial' => 'Part paid',
            'sent' => 'Due',
            'draft' => 'Draft',
            'void' => 'Void',
            'refunded' => 'Refunded',
            default => ucfirst($status),
        };
    }

    private static function statusTone(string $status): string
    {
        return match ($status) {
            'paid' => 'pass',
            'partial' => 'retake',
            'sent' => 'due',
            'void' => 'fail',
            default => 'neutral',
        };
    }

    private static function date(string $value, string $format = 'M j, Y'): string
    {
        $time = strtotime($value !== '' ? $value : 'now');
        return date($format, $time !== false ? $time : time());
    }

    private static function logo(): string
    {
        if (self::$logo !== null) {
            return self::$logo;
        }
        $path = App::root() . '/public_html/assets/img/brand/logo-180.png';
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
