<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;
use Sowi\Support\Ids;

/**
 * Client messaging over the Jackisa hub (WhatsApp and email). Every message is
 * written to `notifications` first, so nothing is lost when the hub is
 * unreachable; bin/cron.php retries queued messages.
 */
final class NotificationService
{
    public static function hasTransport(): bool
    {
        return HubClient::enabled() || SmtpMailer::enabled();
    }

    public static function otpEmail(string $email, string $code, int $minutes): string
    {
        $html = self::shell('Your sign-in code', 'Use this code to sign in to SOWI Home Care.',
            '<p style="font-size:15px;color:#4a4550;margin:0 0 18px">Enter this code to continue. It expires in ' . $minutes . ' minutes.</p>'
            . '<div style="font-family:ui-monospace,Menlo,monospace;font-size:34px;letter-spacing:.28em;font-weight:700;color:#6c0ba9;background:#f6f1fa;border-radius:14px;padding:18px 22px;text-align:center">' . e($code) . '</div>'
            . '<p style="font-size:13px;color:#8a8494;margin:18px 0 0">If you did not request this code, you can ignore this email. Never share it.</p>');
        return self::send('email', $email, 'otp', $html, 'Your SOWI Home Care sign-in code', null, null, null, false);
    }

    public static function otpWhatsApp(string $phone, string $code, int $minutes): string
    {
        $body = "Your SOWI Home Care sign-in code is *{$code}*. It expires in {$minutes} minutes. Never share it.";
        return self::send('whatsapp', $phone, 'otp', $body, null, null, null, null, false, [
            'title'   => 'Your sign-in code',
            'footer'  => 'Jackisa Office',
            'actions' => [
                ['type' => 'copy', 'title' => 'Copy code', 'payload' => $code],
            ],
        ]);
    }

    // ── Bookings ────────────────────────────────────────────────────────────

    public static function bookingReceived(array $b, ?array $user = null): void
    {
        $user = $user ?: UserService::find((string) ($b['user_id'] ?? ''));
        $phone = (string) ($b['contact_phone'] ?? '') ?: (string) ($user['phone'] ?? '');
        $email = (string) ($b['contact_email'] ?? '') ?: (string) ($user['email'] ?? '');
        $first = explode(' ', (string) ($user['full_name'] ?? 'there'))[0];
        $when = self::when($b);
        $body = "Thank you, $first.\nWe have your care request *{$b['ref']}* for {$b['service_name']}.\n$when\n"
            . 'A care coordinator will call to confirm the plan and match a caregiver.' . self::sign();
        if ($phone !== '') {
            $actions = [['type' => 'url', 'title' => 'View request', 'payload' => absolute_url('/booking/' . $b['ref'])]];
            if (self::callNumber() !== '') {
                $actions[] = ['type' => 'call', 'title' => 'Call us', 'payload' => self::callNumber()];
            }
            self::send('whatsapp', $phone, 'booking_received', $body, null, $b['user_id'] ?? null, $b['id'], null, true, [
                'title'   => 'Care request received',
                'footer'  => 'Jackisa Office',
                'actions' => $actions,
            ]);
        }
        if ($email !== '') {
            $html = self::shell('We have your care request', 'A coordinator will call to confirm.',
                '<p style="font-size:15px;color:#4a4550">Thank you, ' . e($first) . '. We have your care request <b>' . e($b['ref']) . '</b> for ' . e($b['service_name']) . '.</p>'
                . '<p style="font-size:15px;color:#4a4550">' . e($when) . '</p>'
                . '<p style="font-size:15px;color:#4a4550">A care coordinator will call you to confirm the plan and match a caregiver.</p>'
                . '<p style="margin:22px 0 0"><a href="' . e(absolute_url('/booking/' . $b['ref'])) . '" style="background:#b20000;color:#fff;padding:13px 22px;border-radius:999px;text-decoration:none;font-size:14px">View your request</a></p>');
            self::send('email', $email, 'booking_received', $html, 'We have your care request ' . $b['ref'], $b['user_id'] ?? null, $b['id']);
        }
        self::adminAlert('New care request ' . $b['ref'] . ' · ' . $b['service_name'] . ' · ' . ($b['city'] ?? '') . ' ' . ($b['zip'] ?? ''), $b['id'] ?? null);
    }

    public static function bookingStatusChanged(array $b, string $status, ?string $note = null): void
    {
        $user = UserService::find((string) ($b['user_id'] ?? ''));
        $phone = (string) ($b['contact_phone'] ?? '') ?: (string) ($user['phone'] ?? '');
        $email = (string) ($b['contact_email'] ?? '') ?: (string) ($user['email'] ?? '');
        $label = ucfirst(str_replace('_', ' ', $status));
        $body = "Update on your care request *{$b['ref']}*: *{$label}*." . ($note ? "\n$note" : '') . self::sign();
        if ($phone !== '') {
            $actions = [['type' => 'url', 'title' => 'View request', 'payload' => absolute_url('/booking/' . $b['ref'])]];
            if (self::callNumber() !== '') {
                $actions[] = ['type' => 'call', 'title' => 'Call us', 'payload' => self::callNumber()];
            }
            self::send('whatsapp', $phone, 'booking_status', $body, null, $b['user_id'] ?? null, $b['id'], null, true, [
                'title'   => 'Care request ' . $label,
                'footer'  => 'Jackisa Office',
                'actions' => $actions,
            ]);
        }
        if ($email !== '') {
            $html = self::shell('Your care request is ' . strtolower($label), 'An update on ' . $b['ref'] . '.',
                '<p style="font-size:15px;color:#4a4550">Your care request <b>' . e($b['ref']) . '</b> is now <b>' . e($label) . '</b>.</p>'
                . ($note ? '<p style="font-size:15px;color:#4a4550">' . e($note) . '</p>' : '')
                . '<p style="margin:22px 0 0"><a href="' . e(absolute_url('/booking/' . $b['ref'])) . '" style="background:#b20000;color:#fff;padding:13px 22px;border-radius:999px;text-decoration:none;font-size:14px">View details</a></p>');
            self::send('email', $email, 'booking_status', $html, 'Update on ' . $b['ref'], $b['user_id'] ?? null, $b['id']);
        }
    }

    // ── Payments ────────────────────────────────────────────────────────────

    public static function paymentReceived(array $invoice, array $payment): void
    {
        $user = UserService::find((string) $invoice['user_id']);
        $body = 'Payment of ' . money($payment['amount_cents']) . " received for invoice *{$invoice['ref']}*. Thank you."
            . ($invoice['status'] === 'paid' ? ' Your balance is clear.' : '') . self::sign();
        if (!empty($user['phone'])) {
            $doc = DocumentService::receipt($invoice, $payment);
            $receiptLink = (string) ($doc['hub_url'] ?? '') ?: absolute_url('/document/' . (string) ($doc['ref'] ?? ''));
            if ($receiptLink !== '') {
                $body .= "\nView: $receiptLink";
            }
            $actions = [['type' => 'url', 'title' => 'View receipt', 'payload' => $receiptLink]];
            if (self::callNumber() !== '') {
                $actions[] = ['type' => 'call', 'title' => 'Call us', 'payload' => self::callNumber()];
            }
            self::send('whatsapp', $user['phone'], 'payment_received', $body, null, $invoice['user_id'], $invoice['booking_id'], $invoice['id'], true, [
                'title'         => 'Payment received',
                'footer'        => 'Jackisa Office',
                'actions'       => $actions,
                'media'         => $receiptLink !== '' ? [
                    'kind'     => 'document',
                    'url'      => $receiptLink,
                    'filename' => (string) ($doc['filename'] ?? ('SOWI-receipt-' . $invoice['ref'] . '.pdf')),
                    'caption'  => $body,
                ] : null,
            ]);
        }
        if (!empty($user['email'])) {
            $html = self::shell('Payment received', 'Thank you for your payment.',
                '<p style="font-size:15px;color:#4a4550">We received ' . e(money($payment['amount_cents'])) . ' for invoice <b>' . e($invoice['ref']) . '</b>.</p>'
                . '<table style="width:100%;font-size:14px;color:#4a4550;margin-top:14px"><tr><td>Amount paid</td><td style="text-align:right">' . e(money($payment['amount_cents'])) . '</td></tr>'
                . '<tr><td>Invoice total</td><td style="text-align:right">' . e(money($invoice['total_cents'])) . '</td></tr>'
                . '<tr><td>Balance</td><td style="text-align:right">' . e(money(max(0, (int) $invoice['total_cents'] - (int) $invoice['amount_paid_cents']))) . '</td></tr></table>');
            self::send('email', $user['email'], 'payment_received', $html, 'Payment received for ' . $invoice['ref'], $invoice['user_id'], $invoice['booking_id']);
        }
        self::adminAlert('Payment ' . money($payment['amount_cents']) . ' · invoice ' . $invoice['ref'] . ' · ' . strtoupper((string) $payment['provider']), $invoice['booking_id'] ?? null);
    }

    public static function invoiceIssued(array $invoice): void
    {
        $user = UserService::find((string) $invoice['user_id']);
        $link = absolute_url('/document/invoice-' . $invoice['ref']);
        $payLink = absolute_url('/pay/' . $invoice['ref']);
        $body = "Invoice *{$invoice['ref']}* for " . money($invoice['total_cents']) . " is attached.\nPay online: $payLink" . self::sign();
        if (!empty($user['phone'])) {
            $doc = DocumentService::ensureInvoice($invoice);
            $pdfLink = (string) ($doc['hub_url'] ?? '') ?: $link;
            $actions = [
                ['type' => 'url', 'title' => 'Pay invoice', 'payload' => absolute_url('/pay/' . $invoice['ref'])],
                ['type' => 'url', 'title' => 'View invoice', 'payload' => $pdfLink],
            ];
            if (self::callNumber() !== '') {
                $actions[] = ['type' => 'call', 'title' => 'Call us', 'payload' => self::callNumber()];
            }
            self::send('whatsapp', $user['phone'], 'invoice_issued', $body, null, $invoice['user_id'], $invoice['booking_id'], $invoice['id'], true, [
                'title'         => 'Invoice ' . $invoice['ref'],
                'footer'        => 'Jackisa Office',
                'actions'       => $actions,
                'media'         => $pdfLink !== '' ? [
                    'kind'     => 'document',
                    'url'      => $pdfLink,
                    'filename' => (string) ($doc['filename'] ?? ('SOWI-invoice-' . $invoice['ref'] . '.pdf')),
                    'caption'  => $body,
                ] : null,
            ]);
        }
        if (!empty($user['email'])) {
            $html = self::shell('Your invoice is ready', 'Invoice ' . $invoice['ref'] . '.',
                '<p style="font-size:15px;color:#4a4550">Invoice <b>' . e($invoice['ref']) . '</b> for ' . e(money($invoice['total_cents'])) . ' is ready.</p>'
                . '<p style="margin:22px 0 0"><a href="' . e($link) . '" style="background:#b20000;color:#fff;padding:13px 22px;border-radius:999px;text-decoration:none;font-size:14px">View invoice</a></p>');
            self::send('email', $user['email'], 'invoice_issued', $html, 'Invoice ' . $invoice['ref'], $invoice['user_id'], $invoice['booking_id']);
        }
    }

    // ── Contact ─────────────────────────────────────────────────────────────

    public static function contactReceived(array $m): void
    {
        self::adminAlert('Website message from ' . $m['name'] . ($m['service'] ? ' · ' . $m['service'] : '') . ' · ' . $m['email']);
        if (!empty($m['phone'])) {
            $body = 'Thank you, ' . $m['name'] . ". We received your message and a care coordinator will reply shortly.\nIf you need care urgently, call " . self::phone() . self::sign();
            $options = null;
            if (self::callNumber() !== '') {
                $options = [
                    'title'   => 'Message received',
                    'footer'  => 'Jackisa Office',
                    'actions' => [['type' => 'call', 'title' => 'Call us', 'payload' => self::callNumber()]],
                ];
            }
            self::send('whatsapp', (string) $m['phone'], 'contact_received', $body, null, null, null, null, false, $options);
        }
        if (!empty($m['email']) && filter_var($m['email'], FILTER_VALIDATE_EMAIL)) {
            $html = self::shell('We received your message', 'A care coordinator will reply shortly.',
                '<p style="font-size:15px;color:#4a4550">Thank you, ' . e($m['name']) . '. A care coordinator will reply to you shortly. If you need care urgently, call ' . e(self::phone()) . '.</p>');
            self::send('email', $m['email'], 'contact_received', $html, 'We received your message', null, null, null, false);
        }
    }

    private static function adminAlert(string $text, ?string $bookingId = null): void
    {
        $wa = (string) Settings::get('business.admin_alert_whatsapp', '');
        $wa = $wa !== '' ? $wa : (string) Settings::get('business.support_whatsapp', '');
        $wa = $wa !== '' ? $wa : (string) Settings::get('business.phone', '');
        if ($wa !== '') {
            self::send('whatsapp', $wa, 'admin_alert', $text . self::sign(), null, null, $bookingId, null, true);
        }
        $email = (string) Settings::get('business.admin_alert_email', '');
        $email = $email !== '' ? $email : (string) Settings::get('business.email', '');
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            self::send('email', $email, 'admin_alert', self::shell('New activity', $text, '<p style="font-size:15px;color:#4a4550">' . e($text) . '</p>'), $text, null, $bookingId, null, true);
        }
    }

    // ── Delivery ────────────────────────────────────────────────────────────

    public static function send(string $channel, string $to, string $template, string $body, ?string $subject = null, ?string $userId = null, ?string $bookingId = null, ?string $invoiceId = null, bool $respectSetting = true, ?array $options = null): string
    {
        $app = App::instance();
        $id = Ids::uuid();
        $app->run(
            'INSERT INTO notifications (id, user_id, booking_id, invoice_id, channel, to_address, template, subject, body, meta) VALUES (?,?,?,?,?,?,?,?,?,?)',
            [$id, $userId, $bookingId, $invoiceId, $channel, $to, $template, $subject, $body, $options !== null ? json_encode($options, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null]
        );
        if ($respectSetting && $channel === 'whatsapp' && !Settings::bool('notifications.whatsapp', true)) {
            $app->run("UPDATE notifications SET status = 'skipped', error = 'disabled in settings' WHERE id = ?", [$id]);
            return 'skipped';
        }
        if ($respectSetting && $channel === 'email' && !Settings::bool('notifications.email', true)) {
            $app->run("UPDATE notifications SET status = 'skipped', error = 'disabled in settings' WHERE id = ?", [$id]);
            return 'skipped';
        }
        return self::deliver($app->one('SELECT * FROM notifications WHERE id = ?', [$id]));
    }

    private static function deliver(array $n): string
    {
        $app = App::instance();
        $isMail = $n['channel'] !== 'whatsapp';
        $hasTransport = $isMail ? (SmtpMailer::enabled() || HubClient::enabled()) : HubClient::enabled();
        if (!$hasTransport) {
            $app->run("UPDATE notifications SET status = 'queued', error = 'no transport configured', attempts = attempts + 1 WHERE id = ?", [$n['id']]);
            if ($app->debug()) {
                $app->log('notify', "[{$n['channel']} to {$n['to_address']}] {$n['body']}");
            }
            return 'queued';
        }
        $meta = null;
        if (!empty($n['meta'])) {
            $decoded = json_decode((string) $n['meta'], true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }
        $media = null;
        if (is_array($meta['media'] ?? null)) {
            $media = $meta['media'];
            unset($meta['media']);
        }
        $res = $isMail ? self::sendMail($n) : HubClient::whatsapp($n['to_address'], $n['body'], $n['template'], $media, $meta);
        $status = $res['ok'] ? 'sent' : ((int) $n['attempts'] >= 4 ? 'failed' : 'queued');
        $app->run(
            'UPDATE notifications SET status = ?, provider_id = ?, error = ?, attempts = attempts + 1' . ($status === 'sent' ? ', sent_at = NOW()' : '') . ' WHERE id = ?',
            [$status, $res['data']['provider_id'] ?? $res['data']['id'] ?? null, $res['ok'] ? null : mb_substr((string) $res['error'], 0, 500), $n['id']]
        );
        return $status;
    }

    /** @return array{ok:bool,status:int,data:array<string,mixed>,error:?string} */
    private static function sendMail(array $n): array
    {
        $subject = (string) ($n['subject'] ?: 'SOWI Home Care');
        $to = [(string) $n['to_address']];
        $replyTo = (string) Settings::get('business.email', '');
        $smtp = null;
        if (SmtpMailer::enabled()) {
            $smtp = SmtpMailer::send($to, $subject, (string) $n['body'], $replyTo !== '' ? $replyTo : null);
            if ($smtp['ok']) {
                return $smtp;
            }
        }
        if (!HubClient::enabled()) {
            return $smtp ?? ['ok' => false, 'status' => 0, 'data' => [], 'error' => 'no mail transport configured'];
        }
        return HubClient::mail($to, $subject, (string) $n['body'], $n['template'], $replyTo !== '' ? $replyTo : null, 'SOWI Home Care');
    }

    public static function retryQueued(): array
    {
        $summary = ['sent' => 0, 'queued' => 0, 'failed' => 0];
        if (!self::hasTransport()) {
            return $summary + ['note' => 'no transport configured'];
        }
        foreach (App::instance()->all("SELECT * FROM notifications WHERE status = 'queued' AND template <> 'otp' AND created_at > NOW() - INTERVAL 2 DAY ORDER BY created_at LIMIT 50") as $n) {
            $summary[self::deliver($n)]++;
        }
        return $summary;
    }

    // ── Branding ────────────────────────────────────────────────────────────

    public static function shell(string $title, string $preheader, string $inner): string
    {
        $logo = absolute_url('/assets/img/brand/logo-full.png');
        return '<div style="background:#faf6f3;padding:30px 12px;font-family:Helvetica,Arial,sans-serif;color:#1a1520">'
            . '<div style="max-width:560px;margin:0 auto;background:#fff;border-radius:18px;overflow:hidden;border:1px solid #efe7e2">'
            . '<div style="padding:22px 30px;border-bottom:3px solid #b20000"><img src="' . e($logo) . '" alt="SOWI Home Care" style="height:46px;width:auto"></div>'
            . '<div style="padding:30px">'
            . '<h1 style="font-family:Georgia,serif;font-weight:400;font-size:26px;margin:0 0 14px;color:#1a1520">' . e($title) . '</h1>'
            . $inner
            . '</div>'
            . '<div style="padding:18px 30px;background:#f6f1fa;color:#6b6473;font-size:12px">SOWI Home Care LLC · ' . e(self::address()) . '<br>' . e(self::phone()) . ' · ' . e((string) Settings::get('business.email', '')) . '<br>Jackisa Office</div>'
            . '</div></div>';
    }

    private static function when(array $b): string
    {
        $date = !empty($b['start_date']) ? date('l, j F Y', strtotime((string) $b['start_date'])) : 'a date to confirm';
        $time = !empty($b['start_time']) ? date('g:i A', strtotime((string) $b['start_time'])) : '';
        $freq = PricingService::FREQUENCIES[$b['frequency'] ?? 'weekly'] ?? '';
        return trim($date . ($time ? ' at ' . $time : '') . ' · ' . $freq);
    }

    private static function sign(): string
    {
        return "\n\nSOWI Home Care · " . self::phone();
    }

    public static function phone(): string
    {
        return PhoneService::pretty((string) Settings::get('business.phone', '+15103903861'));
    }

    private static function callNumber(): string
    {
        $digits = preg_replace('/\D/', '', (string) Settings::get('business.phone', '+15103903861'));
        return $digits === '' ? '' : '+' . $digits;
    }

    public static function address(): string
    {
        return (string) Settings::get('business.address', '1900 Powell Street, Ste 600 & 700') . ', '
            . (string) Settings::get('business.city', 'Emeryville') . ', '
            . (string) Settings::get('business.state', 'CA') . ' ' . (string) Settings::get('business.zip', '94608');
    }
}
