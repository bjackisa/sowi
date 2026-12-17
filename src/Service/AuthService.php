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

    // ── Passwordless email sign-in ─────────────────────────────────────────

    /** @return array{sent:bool,debug_code?:string,error?:string} */
    public static function requestOtp(string $email): array
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['sent' => false, 'error' => 'Enter a valid email address.'];
        }
        if (!RateLimiter::hit('otp:' . $email, 5, 900)) {
            return ['sent' => false, 'error' => 'Too many codes requested. Try again in a few minutes.'];
        }
        $app = App::instance();
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $app->run(
            "INSERT INTO otp_codes (identifier, purpose, code_hash, expires_at) VALUES (?, 'login', ?, DATE_ADD(NOW(), INTERVAL ? SECOND))",
            [$email, hash('sha256', $code), (int) $app->config('security.otp_ttl', 600)]
        );
        NotificationService::otpEmail($email, $code, (int) round(((int) $app->config('security.otp_ttl', 600)) / 60));
        $out = ['sent' => true];
        if ($app->debug() || !NotificationService::hasTransport()) {
            $out['debug_code'] = $code;
        }
        return $out;
    }

    public static function verifyOtp(string $email, string $code): bool
    {
        $email = strtolower(trim($email));
        $app = App::instance();
        $row = $app->one(
            "SELECT * FROM otp_codes WHERE identifier = ? AND purpose = 'login' AND consumed_at IS NULL
             AND expires_at > NOW() ORDER BY id DESC LIMIT 1",
            [$email]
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
