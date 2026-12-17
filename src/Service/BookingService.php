<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;
use Sowi\Support\Ids;

/** Care bookings: creation from a quote, lifecycle, reminders and history. */
final class BookingService
{
    public const STATUSES = ['requested', 'assessment', 'quoted', 'scheduled', 'in_progress', 'completed', 'cancelled'];

    /**
     * @return array{booking:array,quote:array,invoice:array}
     */
    public static function create(array $user, array $input, array $quote): array
    {
        $app = App::instance();
        $service = $quote['service'];
        $ref = Ids::ref('BK', 'bookings');
        $id = Ids::uuid();
        $requiresAssessment = (bool) ($quote['requires_assessment'] ?? false);
        $status = $requiresAssessment ? 'assessment' : 'requested';
        $app->run(
            'INSERT INTO bookings (id, ref, user_id, care_recipient_id, service_id, service_code, service_name, status, frequency,
                start_date, end_date, days_of_week, start_time, hours_per_visit, visits_per_week, hourly_rate_cents, estimated_hours_week,
                subtotal_cents, tax_cents, total_cents, deposit_cents, address_line1, address_line2, city, state, zip, county, care_notes, source)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$id, $ref, $user['id'], $input['care_recipient_id'] ?? null, $service['id'], $service['code'], $service['name'], $status,
             $quote['frequency'], $input['start_date'] ?? null, $input['end_date'] ?? null, $input['days_of_week'] ?? null,
             $input['start_time'] ?? null, $quote['hours_per_visit'], $quote['visits_per_week'], $quote['rate_cents'],
             $quote['weekly_hours'], $quote['subtotal_cents'], $quote['tax_cents'], $quote['total_cents'], $quote['deposit_cents'],
             $input['address_line1'] ?? null, $input['address_line2'] ?? null, $input['city'] ?? null, $input['state'] ?? 'CA',
             $input['zip'] ?? null, $input['county'] ?? null, $input['care_notes'] ?? null, $input['source'] ?? 'web']
        );
        $app->run('INSERT INTO booking_history (booking_id, status, note, actor_type, actor_id) VALUES (?,?,?,?,?)',
            [$id, $status, 'Care request submitted', 'client', $user['id']]);

        $quoteRow = self::storeQuote($user['id'], $id, $quote, $input);
        $invoice = InvoiceService::create($user, self::get($id) ?? [], $quoteRow);
        $booking = self::get($id) ?? [];
        NotificationService::bookingReceived($booking, $user);
        EventService::emit('booking.created', 'booking', $id, [
            'ref' => $ref, 'service' => $service['code'], 'total_cents' => $quote['total_cents'], 'county' => $input['county'] ?? null,
        ]);
        return ['booking' => $booking, 'quote' => $quoteRow, 'invoice' => $invoice];
    }

    private static function storeQuote(string $userId, string $bookingId, array $quote, array $input): array
    {
        $id = Ids::uuid();
        $ref = Ids::ref('QT', 'quotes');
        App::instance()->run(
            'INSERT INTO quotes (id, ref, user_id, booking_id, status, line_items, subtotal_cents, discount_cents, tax_cents, total_cents, deposit_cents, valid_until, notes)
             VALUES (?,?,?,?,?,?,?,?,?,?,?, DATE_ADD(CURDATE(), INTERVAL 7 DAY), ?)',
            [$id, $ref, $userId, $bookingId, 'sent', json_encode($quote['line_items'], JSON_UNESCAPED_SLASHES),
             $quote['subtotal_cents'], 0, $quote['tax_cents'], $quote['total_cents'], $quote['deposit_cents'],
             'Care plan priced for ' . $quote['frequency_label'] . '.']
        );
        $row = App::instance()->one('SELECT * FROM quotes WHERE id = ?', [$id]) ?? [];
        $row['line_items'] = $quote['line_items'];
        return $row;
    }

    /** @return array<string,mixed>|null */
    public static function get(string $id): ?array
    {
        $row = App::instance()->one(
            'SELECT b.*, u.full_name AS contact_name, u.email AS contact_email, u.phone AS contact_phone, s.image AS service_image, s.slug AS service_slug
             FROM bookings b JOIN users u ON u.id = b.user_id LEFT JOIN services s ON s.id = b.service_id WHERE b.id = ?',
            [$id]
        );
        return $row ? self::present($row) : null;
    }

    /** @return array<string,mixed>|null */
    public static function byRef(string $ref): ?array
    {
        $row = App::instance()->one(
            'SELECT b.*, u.full_name AS contact_name, u.email AS contact_email, u.phone AS contact_phone, s.image AS service_image, s.slug AS service_slug
             FROM bookings b JOIN users u ON u.id = b.user_id LEFT JOIN services s ON s.id = b.service_id WHERE b.ref = ?',
            [$ref]
        );
        return $row ? self::present($row) : null;
    }

    /** @return array<int,array<string,mixed>> */
    public static function forUser(string $userId): array
    {
        return array_map([self::class, 'present'], App::instance()->all(
            'SELECT b.*, s.image AS service_image, s.slug AS service_slug FROM bookings b LEFT JOIN services s ON s.id = b.service_id
             WHERE b.user_id = ? ORDER BY b.created_at DESC', [$userId]
        ));
    }

    /** @return array<int,array<string,mixed>> */
    public static function all(?string $status = null, int $limit = 300): array
    {
        $sql = 'SELECT b.*, u.full_name AS contact_name, u.email AS contact_email, u.phone AS contact_phone, s.image AS service_image
                FROM bookings b JOIN users u ON u.id = b.user_id LEFT JOIN services s ON s.id = b.service_id';
        $params = [];
        if ($status && in_array($status, self::STATUSES, true)) {
            $sql .= ' WHERE b.status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY b.created_at DESC LIMIT ' . max(1, min(1000, $limit));
        return array_map([self::class, 'present'], App::instance()->all($sql, $params));
    }

    public static function present(array $b): array
    {
        $b['care_plan'] = is_string($b['care_plan'] ?? null) ? (json_decode($b['care_plan'], true) ?: []) : ($b['care_plan'] ?? []);
        foreach (['hours_per_visit', 'estimated_hours_week'] as $k) {
            $b[$k] = (float) $b[$k];
        }
        foreach (['visits_per_week', 'hourly_rate_cents', 'subtotal_cents', 'tax_cents', 'total_cents', 'deposit_cents'] as $k) {
            $b[$k] = (int) $b[$k];
        }
        $b['status_label'] = ucfirst(str_replace('_', ' ', (string) $b['status']));
        return $b;
    }

    public static function updateStatus(string $id, string $status, ?string $note = null, string $actorType = 'staff', ?string $actorId = null): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new \InvalidArgumentException('Unknown booking status.');
        }
        $app = App::instance();
        $before = self::get($id);
        if (!$before) {
            throw new \InvalidArgumentException('Booking not found.');
        }
        $app->run('UPDATE bookings SET status = ? WHERE id = ?', [$status, $id]);
        $app->run('INSERT INTO booking_history (booking_id, status, note, actor_type, actor_id) VALUES (?,?,?,?,?)',
            [$id, $status, $note, $actorType, $actorId]);
        EventService::emit('booking.status_changed', 'booking', $id, ['ref' => $before['ref'], 'status' => $status]);
        if ($before['status'] !== $status) {
            NotificationService::bookingStatusChanged($before, $status, $note);
        }
    }

    public static function assignCaregiver(string $id, ?string $caregiverId): void
    {
        App::instance()->run('UPDATE bookings SET assigned_caregiver_id = ? WHERE id = ?', [$caregiverId, $id]);
        $b = self::get($id);
        if ($b) {
            App::instance()->run('INSERT INTO booking_history (booking_id, status, note, actor_type) VALUES (?,?,?,?)',
                [$id, $b['status'], $caregiverId ? 'Caregiver assigned' : 'Caregiver unassigned', 'staff']);
        }
    }

    /** Called after a payment succeeds; confirms the schedule on a deposit. */
    public static function markPaid(string $bookingId, array $invoice): void
    {
        $b = self::get($bookingId);
        if (!$b || in_array($b['status'], ['cancelled', 'completed'], true)) {
            return;
        }
        if (in_array($b['status'], ['requested', 'quoted', 'assessment'], true)) {
            App::instance()->run("UPDATE bookings SET status = 'scheduled' WHERE id = ?", [$bookingId]);
            App::instance()->run('INSERT INTO booking_history (booking_id, status, note, actor_type) VALUES (?,?,?,?)',
                [$bookingId, 'scheduled', 'Deposit received, care scheduled', 'system']);
            EventService::emit('booking.scheduled', 'booking', $bookingId, ['ref' => $b['ref']]);
        }
    }

    /** @return array{checked:int,sent:int} */
    public static function sendReminders(): array
    {
        $app = App::instance();
        $rows = $app->all(
            "SELECT b.*, u.email AS contact_email, u.phone AS contact_phone FROM bookings b JOIN users u ON u.id = b.user_id
             WHERE b.status IN ('scheduled','in_progress') AND b.start_date = DATE_ADD(CURDATE(), INTERVAL 1 DAY)
             AND NOT EXISTS (SELECT 1 FROM notifications n WHERE n.booking_id = b.id AND n.template = 'visit_reminder' AND n.created_at > NOW() - INTERVAL 2 DAY)
             LIMIT 100"
        );
        $sent = 0;
        foreach ($rows as $b) {
            $b = self::present($b);
            $when = date('l, j F', strtotime((string) $b['start_date'])) . ($b['start_time'] ? ' at ' . date('g:i A', strtotime((string) $b['start_time'])) : '');
            $body = 'A reminder that your caregiver visits tomorrow, ' . $when . '.' . "\n\nSOWI Home Care";
            if (!empty($b['contact_phone'])) {
                NotificationService::send('whatsapp', $b['contact_phone'], 'visit_reminder', $body, null, $b['user_id'], $b['id']);
                $sent++;
            } elseif (!empty($b['contact_email'])) {
                NotificationService::send('email', $b['contact_email'], 'visit_reminder', NotificationService::shell('Visit reminder', $when, '<p style="font-size:15px;color:#4a4550">Your caregiver visits tomorrow, ' . e($when) . '.</p>'), 'Visit reminder', $b['user_id'], $b['id']);
                $sent++;
            }
        }
        return ['checked' => count($rows), 'sent' => $sent];
    }

    /** @return array<int,array<string,mixed>> */
    public static function history(string $bookingId): array
    {
        return App::instance()->all('SELECT * FROM booking_history WHERE booking_id = ? ORDER BY created_at ASC', [$bookingId]);
    }
}
