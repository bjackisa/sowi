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
        $email = strtolower(trim($r->string('email')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::invalid(['email' => 'Enter a valid email address.']);
        }
        $res = AuthService::requestOtp($email);
        if (!$res['sent']) {
            Response::error('429', (string) ($res['error'] ?? 'Could not send the code.'), 429);
        }
        Response::ok($res);
    }

    public static function verify(Request $r): void
    {
        $email = strtolower(trim($r->string('email')));
        if (!AuthService::verifyOtp($email, $r->string('code'))) {
            Response::error('401', 'That code is not valid or has expired.', 401);
        }
        $user = UserService::findByEmail($email);
        if (!$user) {
            $name = ucwords(str_replace(['.', '_', '-'], ' ', strstr($email, '@', true) ?: 'Client'));
            $user = UserService::findOrCreate($name, $email);
        }
        $remember = $r->bool('remember');
        $token = AuthService::issueSession((string) $user['id'], $remember);
        self::cookie(AuthService::SESSION_COOKIE, $token, (int) App::instance()->config('security.session_days', 30) * 86400);
        Response::ok(['token' => $token, 'user' => UserService::public($user)]);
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
