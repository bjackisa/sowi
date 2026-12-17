<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;
use Throwable;

/**
 * Runs the scheduled jobs from ordinary web traffic when the hosting panel has
 * no cron entry. A database timestamp keeps it to one pass every five minutes,
 * and bin/cron.php remains the preferred path when cron is available.
 */
final class SchedulerService
{
    public static function runDue(): void
    {
        try {
            $app = App::instance();
            $last = $app->one("SELECT started_at FROM cron_runs WHERE job = 'scheduler' ORDER BY id DESC LIMIT 1");
            if ($last && strtotime((string) $last['started_at']) > time() - 300) {
                return;
            }
            $app->run("INSERT INTO cron_runs (job, started_at) VALUES ('scheduler', NOW())");
            $id = (int) $app->pdo()->lastInsertId();
            $summary = [];
            foreach (self::jobs() as $name => $job) {
                try {
                    $summary[$name] = $job();
                } catch (Throwable $e) {
                    $summary[$name] = ['error' => $e->getMessage()];
                }
            }
            $app->run('UPDATE cron_runs SET summary = ?, finished_at = NOW() WHERE id = ?', [json_encode($summary), $id]);
        } catch (Throwable) {
            // A scheduled job must never break the page that happened to trigger it.
        }
    }

    /** @return array<string,callable> */
    private static function jobs(): array
    {
        $app = App::instance();
        return [
            'notifications.retry' => fn () => NotificationService::retryQueued(),
            'settlements.sync' => fn () => SettlementService::syncPending(),
            'webhooks.deliver' => fn () => EventService::deliverWebhooks(),
            'bookings.reminders' => fn () => BookingService::sendReminders(),
            'housekeeping' => fn () => [
                'sessions' => $app->run('DELETE FROM user_sessions WHERE expires_at < NOW() - INTERVAL 7 DAY')->rowCount(),
                'otp' => $app->run('DELETE FROM otp_codes WHERE created_at < NOW() - INTERVAL 2 DAY')->rowCount(),
                'limits' => $app->run('DELETE FROM rate_limits WHERE window_start < NOW() - INTERVAL 1 DAY')->rowCount(),
            ],
        ];
    }
}
