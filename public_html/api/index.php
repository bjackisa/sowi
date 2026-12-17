<?php
declare(strict_types=1);

/**
 * SOWI Home Care API front controller, /api/v1/*
 * JSON in, JSON out. Every route is documented in src/routes.php and served
 * from GET /api/v1/openapi.json.
 */

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';
require_once dirname(__DIR__, 2) . '/src/View/helpers.php';

use Sowi\App;
use Sowi\Http\Request;
use Sowi\Http\Response;
use Sowi\Http\Router;
use Sowi\Support\RateLimiter;

$app = App::boot();

$origins = (array) $app->config('cors.allowed_origins', ['*']);
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
if ($origin !== '' && (in_array('*', $origins, true) || in_array($origin, $origins, true))) {
    header('Access-Control-Allow-Origin: ' . (in_array('*', $origins, true) ? '*' : $origin));
    header('Vary: Origin');
}
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Api-Key, X-Api-Secret, X-Sowi-Client, X-Staff-Token, Stripe-Signature');
header('Access-Control-Allow-Methods: GET, POST, PATCH, PUT, DELETE, OPTIONS');
header('Access-Control-Max-Age: 86400');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (!RateLimiter::hit('api:' . (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'), (int) $app->config('security.api_rate_per_min', 240), 60)) {
    Response::error('429', 'Too many requests. Slow down and try again.', 429);
}

try {
    $request = Request::fromGlobals('/api/v1');
    $router = new Router();
    (require dirname(__DIR__, 2) . '/src/routes.php')($router);
    $router->dispatch($request);
} catch (Throwable $e) {
    $app->log('error', 'api exception', ['error' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
    $payload = ['error' => '500', 'error_text' => $app->debug() ? $e->getMessage() : 'Something went wrong. Please try again.'];
    if ($app->debug()) {
        $payload['trace'] = explode("\n", $e->getTraceAsString());
    }
    Response::emit(['errors' => $payload], 500);
}
