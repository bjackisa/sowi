<?php
declare(strict_types=1);

namespace Sowi\Controller;

use Sowi\App;
use Sowi\Http\Request;
use Sowi\Http\Response;
use Sowi\Http\Router;
use Sowi\Service\Settings;

final class MetaController
{
    public static function health(Request $r): void
    {
        $db = true;
        try {
            App::instance()->value('SELECT 1');
        } catch (\Throwable $e) {
            $db = false;
        }
        Response::ok([
            'service' => 'SOWI Home Care',
            'time' => date('c'),
            'database' => $db ? 'ok' : 'down',
            'stripe_mode' => \Sowi\Service\StripeGateway::mode(),
            'hub' => \Sowi\Service\HubClient::enabled() ? 'enabled' : 'disabled',
        ]);
    }

    public static function config(Request $r): void
    {
        Response::ok([
            'business' => [
                'name' => Settings::get('business.name'),
                'tagline' => Settings::get('business.tagline'),
                'phone' => Settings::get('business.phone'),
                'email' => Settings::get('business.email'),
                'address' => \Sowi\Service\NotificationService::address(),
                'license' => Settings::get('business.license'),
                'counties' => Settings::get('business.counties', []),
                'hours' => Settings::get('business.hours'),
            ],
            'currency' => 'USD',
            'stripe' => [
                'mode' => \Sowi\Service\StripeGateway::mode(),
                'demo' => \Sowi\Service\StripeGateway::demo(),
                'publishable_key' => \Sowi\Service\StripeGateway::publishableKey(),
            ],
            'pricing' => [
                'min_hours' => (int) Settings::get('pricing.min_hours', 4),
                'deposit_percent' => (int) Settings::get('pricing.deposit_percent', 25),
                'commission_bps' => (int) Settings::get('commission.bps', 250),
            ],
            'locations' => \Sowi\Service\LocationService::tree(),
        ]);
    }

    public static function openapi(Request $r, Router $router): void
    {
        $paths = [];
        foreach ($router->routes() as $route) {
            $pattern = $route['pattern'];
            $oaPath = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '{$1}', $pattern) ?: $pattern;
            $method = strtolower($route['method']);
            $doc = $route['doc'] ?? [];
            $paths[$oaPath][$method] = [
                'summary' => $doc['summary'] ?? ($route['method'] . ' ' . $pattern),
                'tags' => [$doc['tag'] ?? 'General'],
                'parameters' => array_map(static fn ($p) => ['name' => $p, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']], $route['params'] ?? []),
                'responses' => ['200' => ['description' => 'OK']],
            ];
        }
        Response::emit([
            'openapi' => '3.1.0',
            'info' => ['title' => 'SOWI Home Care API', 'version' => '1.0', 'description' => 'Care booking, payments, ledger and integrations for SOWI Home Care.'],
            'servers' => [['url' => rtrim((string) App::instance()->config('app.base_url'), '/') . '/api/v1']],
            'paths' => $paths,
        ]);
    }
}
