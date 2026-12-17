<?php
declare(strict_types=1);

namespace Sowi\Controller\Admin;

use Sowi\App;
use Sowi\Http\Request;
use Sowi\Http\Response;
use Sowi\Middleware\Auth;
use Sowi\Service\AddressService;
use Sowi\Service\AuthService;
use Sowi\Service\BookingService;
use Sowi\Service\CatalogService;
use Sowi\Service\DocumentService;
use Sowi\Service\EventService;
use Sowi\Service\InvoiceService;
use Sowi\Service\LedgerService;
use Sowi\Service\PaymentService;
use Sowi\Service\ReportService;
use Sowi\Service\ResourceRegistry;
use Sowi\Service\SettlementService;
use Sowi\Service\Settings;
use Sowi\Service\StripeGateway;
use Sowi\Support\Ids;

final class AdminController
{
    public static function login(Request $r): void
    {
        $res = AuthService::staffLogin($r->string('username'), $r->string('password'));
        if (!$res['ok']) {
            Response::error('401', (string) $res['error'], 401);
        }
        Response::ok(['token' => $res['token'], 'staff' => $res['staff']]);
    }

    public static function logout(Request $r): void
    {
        $token = $r->header('x-staff-token') ?: $r->cookie(AuthService::STAFF_COOKIE);
        if ($token) {
            AuthService::staffLogout($token);
        }
        Response::ok(['ok' => true]);
    }

    public static function me(Request $r): void
    {
        $staff = Auth::staff($r);
        if (!$staff) {
            Response::error('401', 'Sign in required', 401);
        }
        Response::ok(['staff' => $staff, 'permissions' => Auth::ROLE_SCOPES[$staff['role']] ?? []]);
    }

    public static function dashboard(Request $r): void
    {
        Auth::requireScope($r, 'reports:read');
        Response::ok(ReportService::dashboard($r->string('from') ?: null, $r->string('to') ?: null));
    }

    public static function bookings(Request $r): void
    {
        Auth::requireScope($r, 'bookings:read');
        Response::ok(['items' => BookingService::all($r->string('status') ?: null)]);
    }

    public static function booking(Request $r, array $args): void
    {
        Auth::requireScope($r, 'bookings:read');
        $b = BookingService::byRef((string) ($args['ref'] ?? ''));
        if (!$b) {
            Response::error('404', 'Booking not found', 404);
        }
        Response::ok(['booking' => $b, 'history' => BookingService::history($b['id'])]);
    }

    public static function updateBooking(Request $r, array $args): void
    {
        Auth::requireScope($r, 'bookings:write');
        $b = BookingService::byRef((string) ($args['ref'] ?? ''));
        if (!$b) {
            Response::error('404', 'Booking not found', 404);
        }
        $fields = [];
        $params = [];
        foreach (['start_date', 'start_time', 'care_notes', 'assigned_caregiver_id'] as $f) {
            if ($r->has($f)) {
                $fields[] = "$f = ?";
                $params[] = $r->string($f) ?: null;
            }
        }
        if ($fields) {
            $params[] = $b['id'];
            App::instance()->run('UPDATE bookings SET ' . implode(', ', $fields) . ' WHERE id = ?', $params);
        }
        if ($r->has('caregiver_id')) {
            BookingService::assignCaregiver($b['id'], $r->string('caregiver_id') ?: null);
        }
        if ($r->string('status') !== '') {
            BookingService::updateStatus($b['id'], $r->string('status'), $r->string('note') ?: null, 'staff', (string) (Auth::actor()['id'] ?? ''));
        } elseif ($r->string('note') !== '') {
            App::instance()->run('INSERT INTO booking_history (booking_id, status, note, actor_type) VALUES (?,?,?,?)', [$b['id'], $b['status'], $r->string('note'), 'staff']);
        }
        Response::ok(['booking' => BookingService::byRef((string) $args['ref'])]);
    }

    public static function clients(Request $r): void
    {
        Auth::requireScope($r, 'clients:read');
        $rows = App::instance()->all(
            'SELECT u.id, u.full_name, u.email, u.phone, u.created_at,
                (SELECT COUNT(*) FROM bookings b WHERE b.user_id = u.id) AS bookings,
                (SELECT COALESCE(SUM(amount_cents),0) FROM payments p WHERE p.user_id = u.id AND p.status = \'succeeded\') AS paid_cents
             FROM users u ORDER BY u.created_at DESC LIMIT 500'
        );
        Response::ok(['items' => $rows]);
    }

    public static function client(Request $r, array $args): void
    {
        Auth::requireScope($r, 'clients:read');
        $user = App::instance()->one('SELECT * FROM users WHERE id = ?', [$args['id'] ?? '']);
        if (!$user) {
            Response::error('404', 'Client not found', 404);
        }
        Response::ok([
            'client' => \Sowi\Service\UserService::public($user),
            'bookings' => BookingService::forUser((string) $user['id']),
            'invoices' => InvoiceService::forUser((string) $user['id']),
            'recipients' => AddressService::recipients((string) $user['id']),
            'documents' => DocumentService::forUser((string) $user['id']),
        ]);
    }

    public static function caregivers(Request $r): void
    {
        Auth::requireScope($r, 'caregivers:read');
        Response::ok(['items' => array_map([self::class, 'presentCaregiver'], App::instance()->all('SELECT * FROM caregivers ORDER BY full_name'))]);
    }

    public static function saveCaregiver(Request $r, array $args = []): void
    {
        Auth::requireScope($r, 'caregivers:write');
        $id = $args['id'] ?? $r->string('id');
        $data = [
            'full_name' => $r->string('full_name'),
            'email' => $r->string('email') ?: null,
            'phone' => \Sowi\Service\PhoneService::e164($r->string('phone')),
            'role' => $r->string('role') ?: 'Caregiver',
            'status' => in_array($r->string('status'), ['active', 'inactive', 'on_leave'], true) ? $r->string('status') : 'active',
            'rating' => $r->float('rating') ?: null,
            'bio' => $r->string('bio') ?: null,
            'certifications' => json_encode($r->input('certifications') ?? []),
            'languages' => json_encode($r->input('languages') ?? []),
        ];
        if ($data['full_name'] === '') {
            Response::invalid(['full_name' => 'Enter the caregiver name.']);
        }
        if ($id !== '') {
            App::instance()->run(
                'UPDATE caregivers SET full_name=?, email=?, phone=?, role=?, status=?, rating=?, bio=?, certifications=?, languages=? WHERE id=?',
                [...array_values($data), $id]
            );
        } else {
            $id = Ids::uuid();
            App::instance()->run(
                'INSERT INTO caregivers (id, full_name, email, phone, role, status, rating, bio, certifications, languages) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$id, ...array_values($data)]
            );
        }
        Response::ok(['caregiver' => self::presentCaregiver(App::instance()->one('SELECT * FROM caregivers WHERE id = ?', [$id]) ?? [])]);
    }

    public static function deleteCaregiver(Request $r, array $args): void
    {
        Auth::requireScope($r, 'caregivers:write');
        App::instance()->run("UPDATE caregivers SET status = 'inactive' WHERE id = ?", [$args['id'] ?? '']);
        Response::ok(['ok' => true]);
    }

    public static function services(Request $r): void
    {
        Auth::requireScope($r, 'services:read');
        Response::ok(['items' => CatalogService::services(false), 'options' => CatalogService::options()]);
    }

    public static function updateService(Request $r, array $args): void
    {
        Auth::requireScope($r, 'services:write');
        $fields = [];
        $params = [];
        foreach (['base_rate_cents', 'min_hours', 'max_hours', 'is_active', 'is_featured'] as $f) {
            if ($r->has($f)) {
                $fields[] = "$f = ?";
                $params[] = $r->input($f);
            }
        }
        if (!$fields) {
            Response::invalid(['base_rate_cents' => 'Nothing to update.']);
        }
        $params[] = $args['id'] ?? '';
        App::instance()->run('UPDATE services SET ' . implode(', ', $fields) . ' WHERE id = ?', $params);
        Response::ok(['ok' => true]);
    }

    public static function invoices(Request $r): void
    {
        Auth::requireScope($r, 'invoices:read');
        Response::ok(['items' => InvoiceService::all(500)]);
    }

    public static function payInvoice(Request $r, array $args): void
    {
        Auth::requireScope($r, 'payments:write');
        $invoice = InvoiceService::byRef((string) ($args['ref'] ?? ''));
        if (!$invoice) {
            Response::error('404', 'Invoice not found', 404);
        }
        $payment = PaymentService::markManual($invoice, $r->string('method', 'cash'), $r->int('amount_cents') ?: null, $r->string('note') ?: null);
        Response::ok(['payment' => $payment, 'invoice' => InvoiceService::byRef((string) $args['ref'])]);
    }

    public static function payments(Request $r): void
    {
        Auth::requireScope($r, 'payments:read');
        Response::ok(['items' => App::instance()->all('SELECT * FROM payments ORDER BY created_at DESC LIMIT 500')]);
    }

    public static function settlements(Request $r): void
    {
        Auth::requireScope($r, 'reports:read');
        Response::ok([
            'summary' => SettlementService::summary($r->string('from') ?: null, $r->string('to') ?: null),
            'items' => App::instance()->all('SELECT * FROM settlements ORDER BY created_at DESC LIMIT 300'),
            'ledger' => LedgerService::trialBalance($r->string('from') ?: null, $r->string('to') ?: null),
            'ledger_totals' => LedgerService::totals($r->string('from') ?: null, $r->string('to') ?: null),
        ]);
    }

    public static function documents(Request $r): void
    {
        Auth::requireScope($r, 'documents:write');
        Response::ok(['items' => App::instance()->all('SELECT id, ref, type, user_id, booking_id, invoice_id, filename, bytes, status, created_at FROM documents ORDER BY created_at DESC LIMIT 300')]);
    }

    public static function sendDocument(Request $r, array $args): void
    {
        Auth::requireScope($r, 'documents:write');
        $doc = DocumentService::byRef((string) ($args['ref'] ?? ''));
        if (!$doc) {
            Response::error('404', 'Document not found', 404);
        }
        $channel = $r->string('channel', 'email');
        $to = $r->string('to');
        if ($to === '') {
            $user = \Sowi\Service\UserService::find((string) $doc['user_id']);
            $to = $channel === 'whatsapp' ? (string) ($user['phone'] ?? '') : (string) ($user['email'] ?? '');
        }
        $ok = DocumentService::send($doc, $channel, $to);
        Response::ok(['sent' => $ok]);
    }

    public static function settings(Request $r): void
    {
        Auth::requireScope($r, 'settings:read');
        $all = Settings::all();
        foreach (['stripe.secret_key', 'stripe.webhook_secret'] as $secret) {
            if (isset($all[$secret])) {
                $all[$secret] = $all[$secret] !== '' ? '********' : '';
            }
        }
        Response::ok(['settings' => $all]);
    }

    public static function updateSettings(Request $r): void
    {
        Auth::requireScope($r, 'settings:write');
        $allowed = [
            'business.name', 'business.phone', 'business.email', 'business.address', 'business.hours', 'business.license',
            'business.support_whatsapp', 'business.admin_alert_whatsapp', 'business.admin_alert_email',
            'pricing.min_hours', 'pricing.deposit_percent', 'pricing.after_hours_multiplier', 'pricing.weekend_multiplier',
            'pricing.cancellation_hours', 'commission.bps', 'notifications.email', 'notifications.whatsapp',
            'booking.lead_time_hours', 'booking.max_horizon_days', 'stripe.mode', 'stripe.demo_simulate',
            'stripe.publishable_key', 'stripe.secret_key', 'stripe.webhook_secret',
        ];
        $settings = (array) $r->input('settings', []);
        $mode = (string) ($settings['stripe.mode'] ?? Settings::get('stripe.mode', 'test'));
        $secret = (string) ($settings['stripe.secret_key'] ?? '');
        if ($secret === '' || $secret === '********') {
            $secret = StripeGateway::secretKey();
        }
        $publishable = (string) ($settings['stripe.publishable_key'] ?? Settings::get('stripe.publishable_key', ''));
        if ($mode === 'live') {
            $errors = [];
            if (!str_starts_with($secret, 'sk_live_')) {
                $errors['stripe.secret_key'] = 'Live mode requires a live Stripe secret key (sk_live_...).';
            }
            if (!str_starts_with($publishable, 'pk_live_')) {
                $errors['stripe.publishable_key'] = 'Live mode requires a live Stripe publishable key (pk_live_...).';
            }
            if ($errors) {
                Response::invalid($errors);
            }
            $settings['stripe.demo_simulate'] = '0';
        }
        $saved = [];
        foreach ($settings as $key => $value) {
            if (!in_array($key, $allowed, true)) {
                continue;
            }
            if (in_array($key, ['stripe.secret_key', 'stripe.webhook_secret'], true) && $value === '********') {
                continue;
            }
            Settings::set($key, $value);
            $saved[] = $key;
        }
        Response::ok(['saved' => $saved]);
    }

    public static function tax(Request $r): void
    {
        Auth::requireScope($r, 'reports:read');
        Response::ok(ReportService::taxReport($r->string('from') ?: date('Y-01-01'), $r->string('to') ?: date('Y-m-d')));
    }

    public static function events(Request $r): void
    {
        Auth::requireScope($r, 'integration_events:read');
        Response::ok(['items' => EventService::since($r->int('after_id'), $r->int('limit', 100), $r->string('event') ?: null)]);
    }

    public static function createApiKey(Request $r): void
    {
        Auth::requireScope($r, 'api_keys:write');
        $name = $r->string('name');
        $scopes = (array) $r->input('scopes', ['*:read']);
        if ($name === '') {
            Response::invalid(['name' => 'Enter a name.']);
        }
        $keyId = 'sw_' . bin2hex(random_bytes(8));
        $secret = 'ss_' . bin2hex(random_bytes(24));
        App::instance()->run('INSERT INTO api_keys (id, key_id, name, secret_hash, scopes) VALUES (?,?,?,?,?)',
            [Ids::uuid(), $keyId, $name, password_hash($secret, PASSWORD_DEFAULT), json_encode($scopes)]);
        Response::created(['key_id' => $keyId, 'secret' => $secret, 'scopes' => $scopes]);
    }

    public static function createWebhook(Request $r): void
    {
        Auth::requireScope($r, 'webhook_endpoints:write');
        $url = $r->string('url');
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            Response::invalid(['url' => 'Enter a valid URL.']);
        }
        $secret = 'whsec_' . bin2hex(random_bytes(16));
        App::instance()->run('INSERT INTO webhook_endpoints (id, name, url, secret, events) VALUES (?,?,?,?,?)',
            [Ids::uuid(), $r->string('name') ?: 'Webhook', $url, $secret, json_encode((array) $r->input('events', ['*']))]);
        Response::created(['secret' => $secret]);
    }

    // ── Generic data explorer ──────────────────────────────────────────────

    public static function resources(Request $r): void
    {
        Auth::requireScope($r, 'reports:read');
        Response::ok(['items' => ResourceRegistry::all()]);
    }

    public static function resourceSchema(Request $r, array $args): void
    {
        self::guardResource($args);
        Response::ok(ResourceRegistry::schema((string) $args['name']));
    }

    public static function resourceList(Request $r, array $args): void
    {
        self::guardResource($args);
        Response::ok(ResourceRegistry::list((string) $args['name'], $r->all()));
    }

    public static function resourceGet(Request $r, array $args): void
    {
        self::guardResource($args);
        $row = ResourceRegistry::get((string) $args['name'], (string) ($args['id'] ?? ''));
        if (!$row) {
            Response::error('404', 'Row not found', 404);
        }
        Response::ok(['row' => $row]);
    }

    public static function resourceCreate(Request $r, array $args): void
    {
        self::guardResource($args);
        [$row, $errors] = ResourceRegistry::create((string) $args['name'], $r->body());
        if ($errors) {
            Response::invalid($errors);
        }
        Response::created(['row' => $row]);
    }

    public static function resourceUpdate(Request $r, array $args): void
    {
        self::guardResource($args);
        [$row, $errors] = ResourceRegistry::update((string) $args['name'], (string) ($args['id'] ?? ''), $r->body());
        if ($errors) {
            Response::invalid($errors);
        }
        Response::ok(['row' => $row]);
    }

    public static function resourceDelete(Request $r, array $args): void
    {
        self::guardResource($args);
        ResourceRegistry::delete((string) $args['name'], (string) ($args['id'] ?? ''));
        Response::ok(['ok' => true]);
    }

    private static function guardResource(array $args): void
    {
        $name = (string) ($args['name'] ?? '');
        if (!ResourceRegistry::exists($name)) {
            Response::error('404', 'Unknown resource', 404);
        }
    }

    private static function presentCaregiver(?array $c): array
    {
        if (!$c) {
            return [];
        }
        $c['certifications'] = is_string($c['certifications'] ?? null) ? (json_decode($c['certifications'], true) ?: []) : ($c['certifications'] ?? []);
        $c['languages'] = is_string($c['languages'] ?? null) ? (json_decode($c['languages'], true) ?: []) : ($c['languages'] ?? []);
        return $c;
    }
}
