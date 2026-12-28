<?php
declare(strict_types=1);

namespace Sowi\Controller;

use Sowi\App;
use Sowi\Http\Request;
use Sowi\Http\Response;
use Sowi\Middleware\Auth;
use Sowi\Service\AddressService;
use Sowi\Service\AuthService;
use Sowi\Service\BookingService;
use Sowi\Service\CatalogService;
use Sowi\Service\InvoiceService;
use Sowi\Service\LocationService;
use Sowi\Service\PaymentService;
use Sowi\Service\PhoneService;
use Sowi\Service\PricingService;
use Sowi\Service\UserService;
use Sowi\Support\Ids;

final class BookingController
{
    public static function quote(Request $r): void
    {
        $errors = self::validateQuote($r);
        if ($errors) {
            Response::invalid($errors);
        }
        try {
            $quote = PricingService::quote($r->body());
        } catch (\InvalidArgumentException $e) {
            Response::error('422', $e->getMessage(), 422);
        }
        Response::ok(['quote' => $quote]);
    }

    public static function create(Request $r): void
    {
        $errors = self::validateQuote($r) + self::validateBooking($r) + self::validateContact($r);
        if ($errors) {
            Response::invalid($errors);
        }
        $customer = Auth::customer($r, true);
        if ($customer && $customer['kind'] === 'session') {
            $user = $customer['user'];
        } else {
            $user = UserService::findOrCreate(
                $r->string('contact.name'),
                $r->string('contact.email'),
                $r->string('contact.phone') ?: null
            );
        }
        $input = $r->body();
        $zip = LocationService::zip((string) ($input['zip'] ?? ''));
        if (!$zip || !$zip['served']) {
            Response::invalid(['zip' => 'We do not yet serve that ZIP code. SOWI covers Alameda and Contra Costa counties.']);
        }
        $input['city'] = $zip['city'];
        $input['county'] = $zip['county'];
        $input['state'] = $zip['state'];

        $recipientId = $r->string('care_recipient_id');
        if ($recipientId === '') {
            $recipientId = AddressService::createRecipient($user['id'], [
                'full_name' => $r->string('recipient.full_name') ?: $user['full_name'],
                'relationship' => $r->string('recipient.relationship'),
                'dob' => $r->string('recipient.dob') ?: null,
                'phone' => $r->string('recipient.phone'),
                'mobility_notes' => $r->string('recipient.mobility_notes'),
                'conditions_summary' => $r->string('recipient.conditions_summary'),
                'allergies' => $r->string('recipient.allergies'),
                'physician_name' => $r->string('recipient.physician_name'),
                'physician_phone' => $r->string('recipient.physician_phone'),
                'preferences' => $r->string('recipient.preferences'),
            ]);
        }
        $input['care_recipient_id'] = $recipientId;
        $input['care_notes'] = $r->string('care_notes');

        $quote = PricingService::quote($input);
        $result = BookingService::create($user, $input, $quote);

        $token = null;
        if (!$customer || $customer['kind'] !== 'session') {
            $token = AuthService::issueSession((string) $user['id']);
            self::setCookie(AuthService::SESSION_COOKIE, $token, (int) App::instance()->config('security.session_days', 30) * 86400);
        }
        $payment = PaymentService::begin($result['invoice'], (int) $quote['due_now_cents'], $user['email'] ?? null);

        Response::created([
            'booking' => $result['booking'],
            'quote' => $result['quote'],
            'invoice' => $result['invoice'],
            'payment' => $payment,
            'token' => $token,
            'due_now_cents' => $quote['due_now_cents'],
        ]);
    }

    public static function show(Request $r, array $args): void
    {
        $booking = BookingService::byRef((string) ($args['ref'] ?? ''));
        if (!$booking) {
            Response::error('404', 'Booking not found', 404);
        }
        $customer = Auth::customer($r, true);
        if (!$customer || $customer['user']['id'] !== $booking['user_id']) {
            Response::error('403', 'Sign in to view this booking.', 403);
        }
        Response::ok(['booking' => $booking, 'history' => BookingService::history($booking['id'])]);
    }

    public static function cancel(Request $r, array $args): void
    {
        $customer = Auth::requireCustomer($r);
        $booking = BookingService::byRef((string) ($args['ref'] ?? ''));
        if (!$booking || $booking['user_id'] !== $customer['user']['id']) {
            Response::error('404', 'Booking not found', 404);
        }
        if (in_array($booking['status'], ['completed', 'cancelled'], true)) {
            Response::error('409', 'This booking cannot be cancelled.', 409);
        }
        BookingService::updateStatus($booking['id'], 'cancelled', $r->string('reason') ?: 'Cancelled by client', 'client', $customer['user']['id']);
        Response::ok(['booking' => BookingService::byRef((string) $args['ref'])]);
    }

    public static function rate(Request $r, array $args): void
    {
        $customer = Auth::requireCustomer($r);
        $booking = BookingService::byRef((string) ($args['ref'] ?? ''));
        if (!$booking || $booking['user_id'] !== $customer['user']['id']) {
            Response::error('404', 'Booking not found', 404);
        }
        $rating = max(1, min(5, $r->int('rating', 5)));
        App::instance()->run(
            'INSERT INTO reviews (id, user_id, booking_id, author, rating, body, source, is_approved) VALUES (?,?,?,?,?,?,?,0)',
            [Ids::uuid(), $customer['user']['id'], $booking['id'], $customer['user']['full_name'], $rating, $r->string('body'), 'site']
        );
        Response::created(['ok' => true]);
    }

    /** @return array<string,string> */
    private static function validateQuote(Request $r): array
    {
        $e = [];
        $service = CatalogService::service($r->string('service_code'));
        if (!$service) {
            $e['service_code'] = 'Choose a care service.';
        }
        $date = $r->string('start_date');
        if ($date === '' || strtotime($date) === false) {
            $e['start_date'] = 'Choose a start date.';
        } elseif (strtotime($date) < strtotime('today')) {
            $e['start_date'] = 'Choose a date in the future.';
        }
        $hours = $r->float('hours_per_visit', 0);
        if ($service && ($hours < (float) $service['min_hours'] || $hours > (float) $service['max_hours'])) {
            $e['hours_per_visit'] = 'Hours must be between ' . $service['min_hours'] . ' and ' . $service['max_hours'] . '.';
        }
        return $e;
    }

    /** @return array<string,string> */
    private static function validateBooking(Request $r): array
    {
        $e = [];
        if ($r->string('address_line1') === '') {
            $e['address_line1'] = 'Enter the care address.';
        }
        $zip = LocationService::zip($r->string('zip'));
        if (!$zip) {
            $e['zip'] = 'Enter a valid 5-digit ZIP code.';
        } elseif (!$zip['served']) {
            $e['zip'] = 'We do not yet serve this ZIP code.';
        }
        return $e;
    }

    /** @return array<string,string> */
    private static function validateContact(Request $r): array
    {
        $e = [];
        if ($r->string('contact.name') === '') {
            $e['contact.name'] = 'Enter your name.';
        }
        if (!filter_var($r->string('contact.email'), FILTER_VALIDATE_EMAIL)) {
            $e['contact.email'] = 'Enter a valid email address.';
        }
        if (!PhoneService::valid($r->string('contact.phone'))) {
            $e['contact.phone'] = 'Enter a valid phone number with the country code (e.g. +1 510 555 0134 or +256 742 459 007).';
        }
        return $e;
    }

    private static function setCookie(string $name, string $value, int $ttl): void
    {
        if (headers_sent()) {
            return;
        }
        setcookie($name, $value, [
            'expires' => time() + $ttl,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
    }
}
