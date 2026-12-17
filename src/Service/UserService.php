<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;
use Sowi\Support\Ids;
use Sowi\Support\Username;

/** Client accounts. Identity is an email address; a phone is kept for WhatsApp. */
final class UserService
{
    public static function find(string $id): ?array
    {
        return App::instance()->one('SELECT * FROM users WHERE id = ?', [$id]);
    }

    public static function findByEmail(string $email): ?array
    {
        return App::instance()->one('SELECT * FROM users WHERE email = ?', [strtolower(trim($email))]);
    }

    /** Find by email or create a lightweight account (used by guest checkout). */
    public static function findOrCreate(string $fullName, string $email, ?string $phone = null): array
    {
        $email = strtolower(trim($email));
        if ($existing = self::findByEmail($email)) {
            return $existing;
        }
        $id = Ids::uuid();
        App::instance()->run(
            'INSERT INTO users (id, username, full_name, email, phone) VALUES (?,?,?,?,?)',
            [$id, Username::generate($fullName), trim($fullName), $email, $phone ? PhoneService::e164($phone) : null]
        );
        EventService::emit('user.created', 'user', $id, ['email' => $email, 'name' => $fullName]);
        return self::find($id) ?? [];
    }

    public static function updateProfile(string $id, array $data): void
    {
        $fields = [];
        $params = [];
        foreach (['full_name', 'phone', 'marketing_opt_in'] as $key) {
            if (array_key_exists($key, $data)) {
                $fields[] = "$key = ?";
                $params[] = $key === 'marketing_opt_in' ? (int) (bool) $data[$key] : $data[$key];
            }
        }
        if (!$fields) {
            return;
        }
        $params[] = $id;
        App::instance()->run('UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ?', $params);
    }

    /** @return array<string,mixed> */
    public static function public(array $user): array
    {
        return [
            'id' => $user['id'],
            'username' => $user['username'],
            'full_name' => $user['full_name'],
            'email' => $user['email'],
            'phone' => $user['phone'],
            'marketing_opt_in' => (bool) $user['marketing_opt_in'],
            'created_at' => $user['created_at'],
        ];
    }
}
