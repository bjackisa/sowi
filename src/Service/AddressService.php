<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;
use Sowi\Support\Ids;

/** Care recipients and saved service addresses. */
final class AddressService
{
    /** @return array<int,array<string,mixed>> */
    public static function recipients(string $userId): array
    {
        return App::instance()->all('SELECT * FROM care_recipients WHERE user_id = ? ORDER BY created_at DESC', [$userId]);
    }

    public static function recipient(string $id): ?array
    {
        return App::instance()->one('SELECT * FROM care_recipients WHERE id = ?', [$id]);
    }

    public static function createRecipient(string $userId, array $data): string
    {
        $name = trim((string) $data['full_name']);
        $dob = $data['dob'] ?: null;
        $existing = App::instance()->one(
            'SELECT id FROM care_recipients WHERE user_id = ? AND full_name = ? AND COALESCE(dob, \'\') = COALESCE(?, \'\') LIMIT 1',
            [$userId, $name, $dob]
        );
        if ($existing) {
            self::updateRecipient((string) $existing['id'], $data);
            return (string) $existing['id'];
        }
        $id = Ids::uuid();
        App::instance()->run(
            'INSERT INTO care_recipients (id, user_id, full_name, relationship, dob, phone, mobility_notes, conditions_summary, allergies, physician_name, physician_phone, preferences)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
            [$id, $userId, $name, $data['relationship'] ?? null, $data['dob'] ?: null,
             PhoneService::e164($data['phone'] ?? null), $data['mobility_notes'] ?? null, $data['conditions_summary'] ?? null,
             $data['allergies'] ?? null, $data['physician_name'] ?? null, $data['physician_phone'] ?? null, $data['preferences'] ?? null]
        );
        return $id;
    }

    public static function updateRecipient(string $id, array $data): void
    {
        $fields = ['full_name', 'relationship', 'dob', 'phone', 'mobility_notes', 'conditions_summary', 'allergies', 'physician_name', 'physician_phone', 'preferences'];
        $set = [];
        $params = [];
        foreach ($fields as $f) {
            if (array_key_exists($f, $data)) {
                $set[] = "$f = ?";
                $params[] = $data[$f] ?: null;
            }
        }
        if (!$set) {
            return;
        }
        $params[] = $id;
        App::instance()->run('UPDATE care_recipients SET ' . implode(', ', $set) . ' WHERE id = ?', $params);
    }

    /** @return array<int,array<string,mixed>> */
    public static function addresses(string $userId): array
    {
        return App::instance()->all('SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, created_at DESC', [$userId]);
    }

    public static function createAddress(string $userId, array $data): string
    {
        $id = Ids::uuid();
        $zip = LocationService::zip((string) ($data['zip'] ?? ''));
        if ((int) ($data['is_default'] ?? 0) === 1) {
            App::instance()->run('UPDATE addresses SET is_default = 0 WHERE user_id = ?', [$userId]);
        }
        App::instance()->run(
            'INSERT INTO addresses (id, user_id, label, recipient_name, line1, line2, city, state, zip, county, access_notes, is_default)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
            [$id, $userId, $data['label'] ?? null, $data['recipient_name'] ?? null, $data['line1'] ?? '', $data['line2'] ?? null,
             $data['city'] ?? ($zip['city'] ?? ''), $data['state'] ?? ($zip['state'] ?? 'CA'), $data['zip'] ?? '',
             $data['county'] ?? ($zip['county'] ?? null), $data['access_notes'] ?? null, (int) ($data['is_default'] ?? 0)]
        );
        return $id;
    }

    public static function defaultAddress(string $userId): ?array
    {
        return App::instance()->one('SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, created_at DESC LIMIT 1', [$userId]);
    }
}
