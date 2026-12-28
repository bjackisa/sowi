<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;
use Sowi\Support\Crypto;
use Sowi\Support\Ids;
use Sowi\Support\RateLimiter;

/** Client sessions, passwordless email sign-in, and staff sessions. */
final class AuthService
{
    public const SESSION_COOKIE = 'sowi_session';
    public const REMEMBER_COOKIE = 'sowi_remember';
    public const STAFF_COOKIE = 'sowi_staff';

    // ── Client sessions ─────────────────────────────────────────────────────

    public static function issueSession(string $userId, bool $remember = false, string $kind = 'session'): string
    {
        $app = App::instance();
        $token = bin2hex(random_bytes(32));
        $days = $kind === 'remember' ? (int) $app->config('security.remember_days', 365) : (int) $app->config('security.session_days', 30);
        $app->run(
            'INSERT INTO user_sessions (id, user_id, token_hash, kind, expires_at, ip, user_agent) VALUES (?,?,?,?, DATE_ADD(NOW(), INTERVAL ? DAY), ?, ?)',
            [Ids::uuid(), $userId, Crypto::hashToken($token), $kind, $days, $_SERVER['REMOTE_ADDR'] ?? null, substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)]
        );
        $app->run('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$userId]);
        return $token;
    }

    /** @return array{user:array,kind:string}|null */
    public static function userFromToken(string $token): ?array
    {
        if ($token === '' || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $row = App::instance()->one(
            "SELECT u.*, s.kind FROM user_sessions s JOIN users u ON u.id = s.user_id
             WHERE s.token_hash = ? AND s.revoked_at IS NULL AND s.expires_at > NOW() AND u.status = 'active'",
            [Crypto::hashToken($token)]
        );
        return $row ? ['user' => $row, 'kind' => (string) $row['kind']] : null;
    }

    public static function revokeToken(string $token): void
    {
        if ($token !== '') {
            App::instance()->run('UPDATE user_sessions SET revoked_at = NOW() WHERE token_hash = ?', [Crypto::hashToken($token)]);
        }
    }

    public static function revokeAllFor(string $userId): void
    {
        App::instance()->run('UPDATE user_sessions SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL', [$userId]);
    }

    // ── Passwordless sign-in: email or WhatsApp ─────────────────────────────

    /**
     * Normalise an email or international phone number into a single OTP identifier.
     * @return array{identifier:string,channel:string}|null
     */
    public static function normalizeIdentifier(string $value): ?array
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (str_contains($value, '@')) {
            $email = strtolower($value);
            return filter_var($email, FILTER_VALIDATE_EMAIL) ? ['identifier' => $email, 'channel' => 'email'] : null;
        }
        $e164 = PhoneService::e164($value);
        $testNumbers = (array) App::instance()->config('security.whatsapp_test_numbers', []);
        if ($e164 && in_array($e164, $testNumbers, true)) {
            return ['identifier' => $e164, 'channel' => 'whatsapp'];
        }
        if (!$e164 || !PhoneService::valid($value)) {
            return null;
        }
        return ['identifier' => $e164, 'channel' => 'whatsapp'];
    }

    /** @return array{sent:bool,queued:bool,channel:string,identifier:string,is_new:bool,debug_code?:string,fallback_email?:string,error?:string} */
    public static function requestOtp(string $identifier): array
    {
        $norm = self::normalizeIdentifier($identifier);
        if (!$norm) {
            return ['sent' => false, 'queued' => false, 'channel' => 'email', 'identifier' => $identifier, 'is_new' => false,
                'error' => 'Enter a valid email address or phone number with the country code (e.g. +256 742 459 007).'];
        }
        $identifier = $norm['identifier'];
        $channel = $norm['channel'];
        if (!RateLimiter::hit('otp:' . $identifier, 5, 900)) {
            return ['sent' => false, 'queued' => false, 'channel' => $channel, 'identifier' => $identifier, 'is_new' => false,
                'error' => 'Too many codes requested. Try again in a few minutes.'];
        }
        $app = App::instance();
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $ttl = (int) $app->config('security.otp_ttl', 600);
        $app->run(
            "INSERT INTO otp_codes (identifier, purpose, code_hash, expires_at) VALUES (?, 'login', ?, DATE_ADD(NOW(), INTERVAL ? SECOND))",
            [$identifier, hash('sha256', $code), $ttl]
        );
        $minutes = (int) round($ttl / 60);
        $status = $channel === 'email'
            ? NotificationService::otpEmail($identifier, $code, $minutes)
            : NotificationService::otpWhatsApp($identifier, $code, $minutes);

        $user = $channel === 'email' ? UserService::findByEmail($identifier) : UserService::findByPhone($identifier);
        $out = [
            'sent' => $status === 'sent',
            'queued' => $status === 'queued',
            'channel' => $channel,
            'identifier' => $identifier,
            'is_new' => $user === null,
        ];
        if ($app->debug() || !NotificationService::hasTransport()) {
            $out['debug_code'] = $code;
        }
        if ($status !== 'sent' && $channel === 'whatsapp' && $user && !empty($user['email'])) {
            $mail = NotificationService::otpEmail((string) $user['email'], $code, $minutes);
            if ($mail === 'sent') {
                $out['fallback_email'] = self::maskEmail((string) $user['email']);
            }
        }
        if (in_array($status, ['failed', 'skipped'], true) && empty($out['fallback_email'])) {
            $out['error'] = 'We could not deliver the code. Try again or use a different sign-in method.';
        }
        return $out;
    }

    public static function verifyOtp(string $identifier, string $code): bool
    {
        $norm = self::normalizeIdentifier($identifier);
        if (!$norm) {
            return false;
        }
        $identifier = $norm['identifier'];
        $app = App::instance();
        $row = $app->one(
            "SELECT * FROM otp_codes WHERE identifier = ? AND purpose = 'login' AND consumed_at IS NULL
             AND expires_at > NOW() ORDER BY id DESC LIMIT 1",
            [$identifier]
        );
        if (!$row || (int) $row['attempts'] >= (int) $app->config('security.otp_max_attempts', 5)) {
            return false;
        }
        $app->run('UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ?', [$row['id']]);
        if (!hash_equals((string) $row['code_hash'], hash('sha256', trim($code)))) {
            return false;
        }
        $app->run('UPDATE otp_codes SET consumed_at = NOW() WHERE id = ?', [$row['id']]);
        return true;
    }

    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        if ($local === '' || $domain === '') {
            return $email;
        }
        return mb_substr($local, 0, 1) . str_repeat('*', max(2, mb_strlen($local) - 1)) . '@' . $domain;
    }

    // ── Staff ──────────────────────────────────────────────────────────────

    /** @return array{ok:bool,token?:string,staff?:array,error?:string} */
    public static function staffLogin(string $username, string $password): array
    {
        $app = App::instance();
        $staff = $app->one("SELECT * FROM staff_users WHERE username = ? AND status = 'active'", [strtolower(trim($username))]);
        if (!$staff || !password_verify($password, (string) $staff['password_hash'])) {
            return ['ok' => false, 'error' => 'Invalid username or password.'];
        }
        $token = bin2hex(random_bytes(32));
        $app->run(
            'INSERT INTO staff_sessions (id, staff_id, token_hash, expires_at) VALUES (?,?,?, DATE_ADD(NOW(), INTERVAL 7 DAY))',
            [Ids::uuid(), $staff['id'], Crypto::hashToken($token)]
        );
        $app->run('UPDATE staff_users SET last_login_at = NOW() WHERE id = ?', [$staff['id']]);
        unset($staff['password_hash']);
        return ['ok' => true, 'token' => $token, 'staff' => $staff];
    }

    public static function staffLogout(string $token): void
    {
        if ($token !== '') {
            App::instance()->run('UPDATE staff_sessions SET revoked_at = NOW() WHERE token_hash = ?', [Crypto::hashToken($token)]);
        }
    }

    /** @return array<string,mixed>|null */
    public static function staffFromToken(string $token): ?array
    {
        if ($token === '' || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $row = App::instance()->one(
            "SELECT s.*, ss.id AS session_id FROM staff_sessions ss JOIN staff_users s ON s.id = ss.staff_id
             WHERE ss.token_hash = ? AND ss.revoked_at IS NULL AND ss.expires_at > NOW() AND s.status = 'active'",
            [Crypto::hashToken($token)]
        );
        if ($row) {
            unset($row['password_hash']);
        }
        return $row ?: null;
    }
}
