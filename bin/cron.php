#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Scheduled jobs, run every 5 minutes from the hosting panel:
 *   php /home/<user>/domains/sowi.jackisa.com/bin/cron.php
 * Jobs: sync commission settlements to the hub, retry queued messages,
 * deliver webhooks, send visit reminders, expire stale tokens.
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';

$app = Sowi\App::boot();
$jobs = [
    'settlements.sync'    => fn () => Sowi\Service\SettlementService::syncPending(),
    'notifications.retry' => fn () => Sowi\Service\NotificationService::retryQueued(),
    'webhooks.deliver'    => fn () => Sowi\Service\EventService::deliverWebhooks(),
    'bookings.reminders'  => fn () => Sowi\Service\BookingService::sendReminders(),
    'housekeeping'        => fn () => [
        'sessions' => $app->run('DELETE FROM user_sessions WHERE expires_at < NOW() - INTERVAL 7 DAY')->rowCount(),
        'otp'      => $app->run('DELETE FROM otp_codes WHERE created_at < NOW() - INTERVAL 2 DAY')->rowCount(),
        'limits'   => $app->run('DELETE FROM rate_limits WHERE window_start < NOW() - INTERVAL 1 DAY')->rowCount(),
        'views'    => $app->run('DELETE FROM page_views WHERE created_at < NOW() - INTERVAL 400 DAY')->rowCount(),
    ],
];
$only = $argv[1] ?? null;
if ($only === '--force') {
    $only = null;
}
foreach ($jobs as $name => $job) {
    if ($only && $only !== $name) {
        continue;
    }
    $app->run('INSERT INTO cron_runs (job, started_at) VALUES (?, NOW())', [$name]);
    $runId = (int) $app->pdo()->lastInsertId();
    try {
        $summary = $job();
    } catch (Throwable $e) {
        $summary = ['error' => $e->getMessage()];
        $app->log('error', "cron $name failed", ['error' => $e->getMessage()]);
    }
    $app->run('UPDATE cron_runs SET summary = ?, finished_at = NOW() WHERE id = ?', [json_encode($summary), $runId]);
    echo $name . ': ' . json_encode($summary) . PHP_EOL;
}
