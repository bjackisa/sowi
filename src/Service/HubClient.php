<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;
use Sowi\Support\Crypto;

/**
 * Signed client for the Jackisa License Hub (lic.jackisa.com).
 * SOWI is registered there as peer "sowi"; every call carries
 *   X-Lic-Peer: sowi
 *   X-Lic-Signature: sha256=HMAC_SHA256(raw JSON body, shared secret)
 * exactly like office.jackisa.com, zuli and officeessentialinteriors.
 */
final class HubClient
{
    public static function enabled(): bool
    {
        $app = App::instance();
        return (bool) $app->config('hub.enabled', false) && (string) $app->config('hub.shared_secret', '') !== '';
    }

    /** @return array{ok:bool,status:int,data:array<string,mixed>,error:?string} */
    public static function post(string $path, array $payload): array
    {
        $app = App::instance();
        if (!self::enabled()) {
            return ['ok' => false, 'status' => 0, 'data' => [], 'error' => 'hub_disabled'];
        }
        $body = (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $url = rtrim((string) $app->config('hub.base_url'), '/') . '/api/v1/' . ltrim($path, '/');
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-Lic-Peer: ' . $app->config('hub.peer', 'sowi'),
                'X-Lic-Signature: ' . Crypto::peerSignature($body, (string) $app->config('hub.shared_secret')),
            ],
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => (int) $app->config('hub.timeout', 20),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($err !== '') {
            $app->log('error', 'hub request failed', ['path' => $path, 'error' => $err]);
            return ['ok' => false, 'status' => 0, 'data' => [], 'error' => $err];
        }
        $json = json_decode((string) $raw, true);
        $data = is_array($json['data'] ?? null) ? $json['data'] : [];
        $error = $json['errors']['error_text'] ?? $json['data']['error'] ?? null;
        return ['ok' => $status >= 200 && $status < 300, 'status' => $status, 'data' => $data, 'error' => $error];
    }

    public static function whatsapp(string $e164, string $body, ?string $template = null, ?array $media = null, ?array $options = null): array
    {
        $payload = ['to' => ltrim($e164, '+'), 'body' => $body, 'template' => $template];
        if ($media) {
            $payload['media'] = $media;
        }
        foreach (['actions', 'buttons', 'title', 'footer'] as $key) {
            if (isset($options[$key])) {
                $payload[$key] = $options[$key];
            }
        }
        return self::post('whapi/send', $payload);
    }

    /** @param array<int,string> $to */
    public static function mail(array $to, string $subject, string $html, ?string $template = null, ?string $replyTo = null, ?string $fromName = null): array
    {
        $payload = ['to' => $to, 'subject' => $subject, 'html' => $html, 'template' => $template, 'raw' => true];
        if ($replyTo !== null && $replyTo !== '') {
            $payload['reply_to'] = $replyTo;
        }
        if ($fromName !== null && $fromName !== '') {
            $payload['from_name'] = $fromName;
        }
        return self::post('mail/send', $payload);
    }

    /**
     * Render branded HTML to a PDF on the hub and optionally deliver it.
     * @param array{to?:string,subject?:string,channel?:string,filename?:string} $opts
     * @return array{ok:bool,base64:?string,error:?string,delivered:mixed}
     */
    /** Settlement posting is opt-in: Stripe settles USD directly, so the hub ledger is not the payout rail. */
    public static function settlementEnabled(): bool
    {
        return self::enabled() && (bool) App::instance()->config('hub.settlement', false);
    }

    public static function pdf(string $html, array $opts = []): array
    {
        $payload = [
            'html' => $html,
            'subject' => $opts['subject'] ?? 'SOWI Home Care document',
            'filename' => $opts['filename'] ?? 'sowi-document.pdf',
            'channel' => $opts['channel'] ?? 'none',
            'to' => $opts['to'] ?? '',
        ];
        $res = self::post('reports/pdf', $payload);
        return [
            'ok' => $res['ok'],
            'base64' => $res['ok'] ? (string) ($res['data']['base64'] ?? '') : null,
            'delivered' => $res['data']['delivered'] ?? null,
            'error' => $res['error'],
        ];
    }

    /**
     * Render, store and optionally deliver a document on the hub.
     *
     * @param array<string,mixed> $document Structured document payload.
     * @param array{subject?:string,document_id?:string,dedupe_key?:string,html?:string,emails?:array<int,string>,whatsapp?:array<int,string>} $opts
     * @return array{ok:bool,status:int,data:array<string,mixed>,error:?string}
     */
    public static function document(array $document, array $opts = []): array
    {
        $payload = [
            'tenant_id' => 'sowi',
            'company_name' => 'SOWI Home Care LLC',
            'company_logo_url' => rtrim((string) App::instance()->config('app.base_url', 'https://sowi.jackisa.com'), '/') . '/assets/img/brand/logo-180.png',
            'event' => 'sowi.document',
            'subject' => $opts['subject'] ?? 'SOWI Home Care document',
            'html' => $opts['html'] ?? '<p>Your SOWI Home Care document is ready.</p>',
            'document' => $document,
            'document_id' => $opts['document_id'] ?? '',
            'dedupe_key' => $opts['dedupe_key'] ?? '',
            'package_name' => 'Enterprise',
        ];
        if (!empty($opts['emails'])) {
            $payload['emails'] = array_values($opts['emails']);
        }
        if (!empty($opts['whatsapp'])) {
            $payload['whatsapp'] = array_values($opts['whatsapp']);
        }
        return self::post('notify', $payload);
    }

    public static function settlement(string $event, array $payload): array
    {
        return self::post('settlements/' . $event, $payload);
    }
}
