<?php
declare(strict_types=1);

namespace Sowi\Middleware;

use Sowi\App;
use Sowi\Http\Request;
use Sowi\Http\Response;
use Sowi\Service\AuthService;
use Sowi\Support\Crypto;

/**
 * Caller authentication. Four caller classes:
 *
 *  1. Customer  : Authorization: Bearer <token> (apps) or the HttpOnly
 *                  `oe_session` / `oe_remember` cookies (website).
 *  2. Staff     : `oe_staff` cookie or `X-Staff-Token` header, with roles.
 *  3. API key   : X-Api-Key + X-Api-Secret with scopes, for other systems
 *                  (same scheme as the Jackisa License Hub).
 *  4. Public    : catalogue, locations, quotes, tracking with ref + phone.
 *
 * Cookie-authenticated writes must send `X-Sowi-Client` (any value). Browsers
 * cannot add custom headers cross-site without a CORS preflight that we deny,
 * which blocks CSRF without tokens in forms.
 */
final class Auth
{
    /** @var array{type:string,id:?string,name?:string,role?:string,scopes?:array} */
    private static array $actor = ['type' => 'system', 'id' => null];

    /** Role → scopes. "*" = everything; "<resource>:read|write". */
    public const ROLE_SCOPES = [
        'owner'       => ['*'],
        'admin'       => ['*'],
        'manager'     => ['*:read', 'bookings:write', 'invoices:write', 'payments:write', 'caregivers:write',
                          'services:write', 'clients:write', 'documents:write', 'settings:write', 'reports:read',
                          'api_keys:write', 'webhook_endpoints:write', 'integration_events:read'],
        'coordinator' => ['bookings:read', 'bookings:write', 'clients:read', 'clients:write', 'caregivers:read',
                          'invoices:read', 'invoices:write', 'payments:read', 'documents:write', 'reports:read',
                          'services:read', 'settings:read', 'integration_events:read'],
        'caregiver'   => ['bookings:read', 'clients:read', 'caregivers:read'],
    ];

    public static function actor(): array
    {
        return self::$actor;
    }

    // ── Customers ──────────────────────────────────────────────────────────

    /**
     * @return array{user:array,kind:string,token:string}|null
     * Remember tokens are only accepted when $allowRemember (checkout prefill, own orders).
     */
    public static function customer(Request $r, bool $allowRemember = false): ?array
    {
        $candidates = [];
        if ($b = $r->bearer()) {
            $candidates[] = [$b, false];
        }
        if ($c = $r->cookie(AuthService::SESSION_COOKIE)) {
            $candidates[] = [$c, true];
        }
        if ($allowRemember && ($c = $r->cookie(AuthService::REMEMBER_COOKIE))) {
            $candidates[] = [$c, true];
        }
        foreach ($candidates as [$token, $viaCookie]) {
            $hit = AuthService::userFromToken($token);
            if (!$hit || ($hit['kind'] === 'remember' && !$allowRemember)) {
                continue;
            }
            if ($viaCookie) {
                self::requireClientHeaderOnWrite($r);
            }
            self::$actor = ['type' => 'customer', 'id' => $hit['user']['id'], 'name' => $hit['user']['username']];
            return ['user' => $hit['user'], 'kind' => $hit['kind'], 'token' => $token];
        }
        return null;
    }

    public static function requireCustomer(Request $r): array
    {
        $c = self::customer($r);
        if (!$c || $c['kind'] !== 'session') {
            Response::error('401', 'Please sign in with your email address to continue.', 401);
        }
        return $c;
    }

    // ── Staff ──────────────────────────────────────────────────────────────

    public static function staff(Request $r): ?array
    {
        $token = $r->header('x-staff-token') ?: $r->cookie(AuthService::STAFF_COOKIE);
        if (!$token || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $row = App::instance()->one(
            "SELECT s.*, ss.id AS session_id FROM staff_sessions ss JOIN staff_users s ON s.id = ss.staff_id
             WHERE ss.token_hash = ? AND ss.revoked_at IS NULL AND ss.expires_at > NOW() AND s.status = 'active'",
            [Crypto::hashToken($token)]
        );
        if (!$row) {
            return null;
        }
        if (!$r->header('x-staff-token')) {
            self::requireClientHeaderOnWrite($r);
        }
        unset($row['password_hash']);
        self::$actor = ['type' => 'staff', 'id' => $row['id'], 'name' => $row['username'], 'role' => $row['role'], 'scopes' => self::ROLE_SCOPES[$row['role']] ?? []];
        return $row;
    }

    // ── API keys ───────────────────────────────────────────────────────────

    public static function apiKey(Request $r): ?array
    {
        $keyId = $r->header('x-api-key');
        $secret = $r->header('x-api-secret');
        if (!$keyId || !$secret) {
            return null;
        }
        $app = App::instance();
        $row = $app->one('SELECT * FROM api_keys WHERE key_id = ? AND is_active = 1', [$keyId]);
        if (!$row || !password_verify($secret, (string) $row['secret_hash'])) {
            $app->log('security', 'api key denied', ['key' => $keyId, 'ip' => $r->ip(), 'path' => $r->path()]);
            Response::error('401', 'Invalid API credentials', 401);
        }
        $app->run('UPDATE api_keys SET last_used_at = NOW() WHERE id = ?', [$row['id']]);
        $scopes = json_decode((string) $row['scopes'], true);
        self::$actor = ['type' => 'api_key', 'id' => (string) $row['key_id'], 'name' => $row['name'], 'scopes' => is_array($scopes) ? $scopes : []];
        return $row;
    }

    /**
     * Staff session OR API key, with a scope check, e.g. requireScope($r, 'orders:write').
     * Returns the actor.
     */
    public static function requireScope(Request $r, string $scope): array
    {
        if (!self::apiKey($r) && !self::staff($r)) {
            Response::error('401', 'Authentication required (staff session or X-Api-Key/X-Api-Secret).', 401);
        }
        if (!self::can($scope)) {
            Response::error('403', "Missing permission: $scope", 403);
        }
        return self::$actor;
    }

    public static function can(string $scope): bool
    {
        $scopes = self::$actor['scopes'] ?? [];
        [$resource, $op] = array_pad(explode(':', $scope, 2), 2, 'read');
        foreach ($scopes as $s) {
            if ($s === '*' || $s === $scope || $s === "$resource:*" || $s === "*:$op" || ($op === 'read' && $s === "$resource:write")) {
                return true;
            }
        }
        return false;
    }

    private static function requireClientHeaderOnWrite(Request $r): void
    {
        if (in_array($r->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true) && $r->header('x-sowi-client') === null) {
            Response::error('403', 'Missing X-Sowi-Client header for a cookie-authenticated request.', 403);
        }
    }
}
