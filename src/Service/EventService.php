<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;
use Sowi\Support\Crypto;

/**
 * Integration outbox. Every meaningful change is written to
 * `integration_events`; other systems either PULL them
 * (GET /api/v1/admin/events?after_id=…) or receive them as signed WEBHOOKS
 * (delivered by bin/cron.php). Events are never lost if a consumer is down.
 *
 * Event names: user.created, user.updated, order.placed, order.status_changed,
 * order.cancelled, payment.pending, payment.paid, payment.failed,
 * product.created, product.updated, review.created, resource.<table>.<op>
 */
final class EventService
{
    public static function emit(string $event, string $entityType, string $entityId, array $payload = []): int
    {
        $app = App::instance();
        $app->run('INSERT INTO integration_events (event, entity_type, entity_id, payload) VALUES (?,?,?,?)',
            [$event, $entityType, $entityId, json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
        return (int) $app->pdo()->lastInsertId();
    }

    /** @return array<int,array<string,mixed>> */
    public static function since(int $afterId, int $limit = 100, ?string $event = null): array
    {
        $sql = 'SELECT * FROM integration_events WHERE id > ?' . ($event ? ' AND event LIKE ?' : '') . ' ORDER BY id ASC LIMIT ' . max(1, min(500, $limit));
        $params = [$afterId];
        if ($event) {
            $params[] = str_replace('*', '%', $event);
        }
        return array_map(static function ($r) {
            $r['id'] = (int) $r['id'];
            $r['payload'] = json_decode((string) $r['payload'], true);
            return $r;
        }, App::instance()->all($sql, $params));
    }

    /** Push new events to every active webhook endpoint (cron). */
    public static function deliverWebhooks(int $batch = 50): array
    {
        $app = App::instance();
        $summary = ['sent' => 0, 'failed' => 0];
        foreach ($app->all('SELECT * FROM webhook_endpoints WHERE is_active = 1') as $ep) {
            $patterns = json_decode((string) $ep['events'], true) ?: ['*'];
            foreach (self::since((int) $ep['last_event_id'], $batch) as $ev) {
                if (!self::matches($ev['event'], $patterns)) {
                    $app->run('UPDATE webhook_endpoints SET last_event_id = ? WHERE id = ?', [$ev['id'], $ep['id']]);
                    continue;
                }
                $body = json_encode(['id' => $ev['id'], 'event' => $ev['event'], 'entity_type' => $ev['entity_type'],
                    'entity_id' => $ev['entity_id'], 'created_at' => $ev['created_at'], 'data' => $ev['payload']], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                [$status, $resp] = self::post((string) $ep['url'], (string) $body, [
                    'Content-Type: application/json',
                    'X-Sowi-Event: ' . $ev['event'],
                    'X-Sowi-Delivery: ' . $ev['id'],
                    'X-Sowi-Signature: ' . Crypto::peerSignature((string) $body, (string) $ep['secret']),
                ]);
                $ok = $status >= 200 && $status < 300;
                $app->run('INSERT INTO webhook_deliveries (endpoint_id, event_id, status, http_status, response) VALUES (?,?,?,?,?)
                           ON DUPLICATE KEY UPDATE status = VALUES(status), http_status = VALUES(http_status), response = VALUES(response), attempts = attempts + 1',
                    [$ep['id'], $ev['id'], $ok ? 'sent' : 'failed', $status, mb_substr($resp, 0, 500)]);
                if (!$ok) {
                    $summary['failed']++;
                    break; // keep order: retry this event next run
                }
                $summary['sent']++;
                $app->run('UPDATE webhook_endpoints SET last_event_id = ? WHERE id = ?', [$ev['id'], $ep['id']]);
            }
        }
        return $summary;
    }

    public static function matches(string $event, array $patterns): bool
    {
        foreach ($patterns as $p) {
            if ($p === '*' || $p === $event || (str_ends_with($p, '.*') && str_starts_with($event, substr($p, 0, -1)))) {
                return true;
            }
        }
        return false;
    }

    /** @return array{0:int,1:string} */
    private static function post(string $url, string $body, array $headers): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15,
        ]);
        $resp = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        return [$status, $err !== '' ? $err : (string) $resp];
    }
}
