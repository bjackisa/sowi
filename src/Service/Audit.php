<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;
use Sowi\Middleware\Auth;

final class Audit
{
    public static function log(string $action, ?string $entityType = null, ?string $entityId = null, array $details = []): void
    {
        $actor = Auth::actor();
        App::instance()->run(
            'INSERT INTO audit_log (actor_type, actor_id, action, entity_type, entity_id, details, ip_address) VALUES (?,?,?,?,?,?,?)',
            [$actor['type'], $actor['id'], $action, $entityType, $entityId,
             $details ? json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
             $_SERVER['REMOTE_ADDR'] ?? null]
        );
    }
}
