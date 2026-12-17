<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;

/** Care services, categories and add-on options. */
final class CatalogService
{
    /** @return array<int,array<string,mixed>> */
    public static function categories(): array
    {
        return App::instance()->all('SELECT * FROM service_categories ORDER BY sort, name');
    }

    /**
     * @param bool $featuredOnly
     * @param string|null $category
     * @return array<int,array<string,mixed>>
     */
    public static function services(bool $featuredOnly = false, ?string $category = null): array
    {
        $sql = 'SELECT s.*, c.name AS category_name FROM services s
                LEFT JOIN service_categories c ON c.code = s.category_code
                WHERE s.is_active = 1';
        $params = [];
        if ($featuredOnly) {
            $sql .= ' AND s.is_featured = 1';
        }
        if ($category !== null && $category !== '') {
            $sql .= ' AND s.category_code = ?';
            $params[] = $category;
        }
        $sql .= ' ORDER BY s.sort, s.name';
        return array_map([self::class, 'present'], App::instance()->all($sql, $params));
    }

    /** @return array<string,mixed>|null */
    public static function service(string $slugOrCode): ?array
    {
        $row = App::instance()->one(
            'SELECT s.*, c.name AS category_name FROM services s
             LEFT JOIN service_categories c ON c.code = s.category_code
             WHERE s.is_active = 1 AND (s.slug = ? OR s.code = ?) LIMIT 1',
            [$slugOrCode, $slugOrCode]
        );
        return $row ? self::present($row) : null;
    }

    /** @return array<int,array<string,mixed>> */
    public static function options(): array
    {
        return array_map(static function (array $o): array {
            $o['price_cents'] = (int) $o['price_cents'];
            $o['is_taxable'] = (bool) $o['is_taxable'];
            return $o;
        }, App::instance()->all('SELECT * FROM service_options WHERE is_active = 1 ORDER BY sort, name'));
    }

    /** @return array<string,mixed> */
    public static function present(array $s): array
    {
        $s['base_rate_cents'] = (int) $s['base_rate_cents'];
        $s['min_hours'] = (float) $s['min_hours'];
        $s['max_hours'] = (float) $s['max_hours'];
        $s['is_featured'] = (bool) $s['is_featured'];
        $s['is_taxable'] = (bool) $s['is_taxable'];
        $s['metadata'] = is_string($s['metadata'] ?? null) ? (json_decode($s['metadata'], true) ?: []) : ($s['metadata'] ?? []);
        $s['highlights'] = $s['metadata']['highlights'] ?? [];
        $s['url'] = '/services/' . $s['slug'];
        $s['from_cents'] = $s['unit'] === 'hour'
            ? (int) round($s['base_rate_cents'] * max(1, $s['min_hours']))
            : $s['base_rate_cents'];
        return $s;
    }

    /** @return array<string,mixed> */
    public static function facets(): array
    {
        $app = App::instance();
        return [
            'categories' => self::categories(),
            'service_count' => (int) $app->value('SELECT COUNT(*) FROM services WHERE is_active = 1'),
            'counties' => $app->all('SELECT county, state, is_primary FROM service_areas ORDER BY sort'),
        ];
    }
}
