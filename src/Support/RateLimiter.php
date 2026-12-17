<?php
declare(strict_types=1);

namespace Sowi\Support;

use Sowi\App;

/** Fixed-window limiter backed by the rate_limits table. */
final class RateLimiter
{
    public static function hit(string $key, int $max, int $windowSeconds): bool
    {
        $app = App::instance();
        $window = (int) (floor(time() / $windowSeconds) * $windowSeconds);
        $bucket = substr(hash('sha256', $key), 0, 40);
        $app->run(
            'INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?, FROM_UNIXTIME(?), 1)
             ON DUPLICATE KEY UPDATE hits = IF(window_start = FROM_UNIXTIME(?), hits + 1, 1), window_start = FROM_UNIXTIME(?)',
            [$bucket, $window, $window, $window]
        );
        $hits = (int) $app->value('SELECT hits FROM rate_limits WHERE bucket = ?', [$bucket]);
        return $hits <= $max;
    }
}
