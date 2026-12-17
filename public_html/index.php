<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/src/View/helpers.php';
require_once dirname(__DIR__) . '/src/View/layout.php';
require_once dirname(__DIR__) . '/src/View/components.php';

use Sowi\Web\PageRouter;

page_boot();

$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
if (str_starts_with($path, '/api/')) {
    require __DIR__ . '/api/index.php';
    exit;
}

PageRouter::dispatch($path);

if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}
\Sowi\Service\SchedulerService::runDue();
