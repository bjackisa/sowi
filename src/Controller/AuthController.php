<?php
declare(strict_types=1);

namespace Sowi\Controller;

use Sowi\App;
use Sowi\Http\Request;
use Sowi\Http\Response;
use Sowi\Middleware\Auth;
use Sowi\Service\AuthService;
use Sowi\Service\UserService;

final class AuthController
{
    public static function requestCode(Request $r): void
    {
        $identifier = trim($r->string('identifier') ?: $r->string('email') ?: $r->string('phone'));
        if ($identifier === '') {
            Response::invalid(['identifier' => 'Enter your email address or phone number.']);
        }
        $res = AuthService::requestOtp($identifier);
        if (!empty($res['error'])) {
            Response::invalid(['identifier' => (string) $res['error']]);
        }
        Response::ok($res);
    }

    public static function verify(Request $r): void
    {
        $identifier = trim($r->string('identifier') ?: $r->string('email') ?: $r->string('phone'));
        $norm = AuthService::normalizeIdentifier($identifier);
        if (!$norm) {
            Response::invalid(['identifier' => 'Enter a valid email address or phone number.']);
        }
        if (!AuthService::verifyOtp($norm['identifier'], $r->string('code'))) {
            Response::error('401', 'That code is not valid or has expired.', 401);
        }
        $email = trim($r->string('email'));
        $user = $norm['channel'] === 'email'
            ? UserService::findByEmail($norm['identifier'])
            : UserService::findByPhone($norm['identifier']);
        if (!$user) {
            $name = trim($r->string('full_name'));
            if ($name === '') {
                $name = $norm['channel'] === 'email'
                    ? ucwords(str_replace(['.', '_', '-'], ' ', strstr($norm['identifier'], '@', true) ?: 'Client'))
                    : 'SOWI Client';
            }
            $user = $norm['channel'] === 'email'
                ? UserService::findOrCreate($name, $norm['identifier'])
                : UserService::findOrCreatePhone($name, $norm['identifier'], filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null);
        }
        $remember = $r->bool('remember');
        $token = AuthService::issueSession((string) $user['id'], $remember);
        self::cookie(AuthService::SESSION_COOKIE, $token, (int) App::instance()->config('security.session_days', 30) * 86400);
        Response::ok(['token' => $token, 'user' => UserService::public($user), 'channel' => $norm['channel']]);
    }

    public static function logout(Request $r): void
    {
        $token = $r->cookie(AuthService::SESSION_COOKIE) ?: (string) $r->bearer();
        if ($token) {
            AuthService::revokeToken($token);
        }
        if (!headers_sent()) {
            setcookie(AuthService::SESSION_COOKIE, '', ['expires' => time() - 3600, 'path' => '/']);
        }
        Response::ok(['ok' => true]);
    }

    public static function me(Request $r): void
    {
        $customer = Auth::customer($r, true);
        if (!$customer) {
            Response::ok(['user' => null]);
        }
        Response::ok(['user' => UserService::public($customer['user']), 'kind' => $customer['kind']]);
    }

    private static function cookie(string $name, string $value, int $ttl): void
    {
        if (headers_sent()) {
            return;
        }
        setcookie($name, $value, [
            'expires' => time() + $ttl, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
    }
}
