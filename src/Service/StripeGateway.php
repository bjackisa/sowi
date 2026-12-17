<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;

/**
 * Thin Stripe client over the REST API (no SDK), matching the dependency-free
 * approach used across the Jackisa systems. A local demo checkout ships with
 * the app; hosted checkout requires a secret key, and live mode requires a
 * live key entered in the back office.
 */
final class StripeGateway
{
    public static function mode(): string
    {
        $mode = (string) Settings::get('stripe.mode', App::instance()->config('stripe.mode', 'test'));
        return $mode === 'live' ? 'live' : 'test';
    }

    public static function demo(): bool
    {
        return self::mode() === 'test'
            && (bool) Settings::get('stripe.demo_simulate', App::instance()->config('stripe.demo_simulate', true));
    }

    public static function publishableKey(): string
    {
        return (string) Settings::get('stripe.publishable_key', App::instance()->config('stripe.publishable_key', ''));
    }

    public static function secretKey(): string
    {
        return (string) Settings::get('stripe.secret_key', App::instance()->config('stripe.secret_key', ''));
    }

    public static function webhookSecret(): string
    {
        return (string) Settings::get('stripe.webhook_secret', App::instance()->config('stripe.webhook_secret', ''));
    }

    public static function configured(): bool
    {
        $key = self::secretKey();
        if ($key === '' || !str_starts_with($key, 'sk_')) {
            return false;
        }
        if (self::mode() === 'live' && str_starts_with($key, 'sk_test_')) {
            return false;
        }
        return true;
    }

    /** Stripe's standard US card fee: 2.9% + 30c. */
    public static function fee(int $amountCents): int
    {
        return (int) round($amountCents * 0.029) + 30;
    }

    /**
     * Create a hosted Checkout Session. Returns the redirect URL.
     * @return array{ok:bool,id?:string,url?:string,error?:string}
     */
    public static function createCheckoutSession(array $invoice, string $successUrl, string $cancelUrl, ?string $email = null): array
    {
        $params = [
            'mode' => 'payment',
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => (string) App::instance()->config('stripe.currency', 'usd'),
                    'unit_amount' => (int) $invoice['total_cents'],
                    'product_data' => [
                        'name' => 'SOWI Home Care invoice ' . $invoice['ref'],
                        'description' => 'Care services and supplies',
                    ],
                ],
            ]],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'metadata' => ['invoice_ref' => $invoice['ref'], 'invoice_id' => $invoice['id']],
            'payment_intent_data' => ['metadata' => ['invoice_ref' => $invoice['ref'], 'invoice_id' => $invoice['id']]],
            'statement_descriptor' => (string) App::instance()->config('stripe.statement_descriptor', 'SOWI HOMECARE'),
        ];
        if ($email && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $params['customer_email'] = $email;
        }
        $res = self::request('POST', 'checkout/sessions', $params);
        if (!$res['ok']) {
            return ['ok' => false, 'error' => $res['error']];
        }
        return ['ok' => true, 'id' => $res['data']['id'] ?? null, 'url' => $res['data']['url'] ?? null];
    }

    /** @return array{ok:bool,data:array<string,mixed>,error:?string} */
    public static function retrieveCheckoutSession(string $id): array
    {
        return self::request('GET', 'checkout/sessions/' . rawurlencode($id), []);
    }

    /** @return array{ok:bool,data:array<string,mixed>,error:?string} */
    public static function createRefund(string $paymentIntent, ?int $amountCents = null): array
    {
        $params = ['payment_intent' => $paymentIntent];
        if ($amountCents !== null) {
            $params['amount'] = $amountCents;
        }
        return self::request('POST', 'refunds', $params);
    }

    public static function verifyWebhook(string $payload, ?string $sigHeader): bool
    {
        $secret = self::webhookSecret();
        if ($secret === '' || !$sigHeader) {
            return false;
        }
        $parts = [];
        foreach (explode(',', $sigHeader) as $piece) {
            $kv = explode('=', trim($piece), 2);
            if (count($kv) === 2) {
                $parts[$kv[0]][] = $kv[1];
            }
        }
        $timestamp = (int) ($parts['t'][0] ?? 0);
        if ($timestamp === 0 || abs(time() - $timestamp) > 300) {
            return false;
        }
        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        foreach ($parts['v1'] ?? [] as $sig) {
            if (hash_equals($expected, $sig)) {
                return true;
            }
        }
        return false;
    }

    /** @return array{ok:bool,data:array<string,mixed>,error:?string} */
    private static function request(string $method, string $path, array $params): array
    {
        $app = App::instance();
        $secret = self::secretKey();
        if ($secret === '') {
            return ['ok' => false, 'data' => [], 'error' => 'Stripe is not configured.'];
        }
        if (self::mode() === 'live' && str_starts_with($secret, 'sk_test_')) {
            return ['ok' => false, 'data' => [], 'error' => 'Live mode requires a live Stripe secret key.'];
        }
        $url = 'https://api.stripe.com/v1/' . ltrim($path, '/');
        $ch = curl_init($method === 'GET' && $params ? $url . '?' . http_build_query($params) : $url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $secret, 'Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_SSL_VERIFYPEER => true,
        ];
        if ($method !== 'GET') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = http_build_query($params);
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($err !== '') {
            $app->log('error', 'stripe request failed', ['path' => $path, 'error' => $err]);
            return ['ok' => false, 'data' => [], 'error' => $err];
        }
        $data = json_decode((string) $raw, true);
        if (!is_array($data)) {
            return ['ok' => false, 'data' => [], 'error' => 'Invalid Stripe response.'];
        }
        if ($status >= 200 && $status < 300) {
            return ['ok' => true, 'data' => $data, 'error' => null];
        }
        return ['ok' => false, 'data' => $data, 'error' => $data['error']['message'] ?? ('Stripe error ' . $status)];
    }
}
