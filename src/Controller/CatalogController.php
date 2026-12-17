<?php
declare(strict_types=1);

namespace Sowi\Controller;

use Sowi\Http\Request;
use Sowi\Http\Response;
use Sowi\Service\CatalogService;
use Sowi\Service\LocationService;

final class CatalogController
{
    public static function services(Request $r): void
    {
        $featured = $r->bool('featured');
        $category = $r->string('category');
        Response::ok(['items' => CatalogService::services($featured, $category ?: null)]);
    }

    public static function service(Request $r, array $args): void
    {
        $service = CatalogService::service((string) ($args['slug'] ?? ''));
        if (!$service) {
            Response::error('404', 'Service not found', 404);
        }
        Response::ok(['service' => $service, 'options' => CatalogService::options()]);
    }

    public static function options(Request $r): void
    {
        Response::ok(['items' => CatalogService::options()]);
    }

    public static function areas(Request $r): void
    {
        Response::ok(LocationService::tree());
    }

    public static function zip(Request $r, array $args): void
    {
        $zip = LocationService::zip((string) ($args['zip'] ?? ''));
        if (!$zip) {
            Response::ok(['found' => false, 'zip' => $args['zip'] ?? '', 'served' => false]);
        }
        Response::ok(['found' => true] + $zip);
    }

    public static function cities(Request $r): void
    {
        Response::ok(['items' => LocationService::cities($r->string('county') ?: null)]);
    }
}
