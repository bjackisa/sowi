<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;

/**
 * US address intelligence for the East Bay: ZIP to city, county and service
 * coverage. SOWI serves Alameda and Contra Costa counties only, so a ZIP that
 * resolves outside them is reported as out of area rather than silently priced.
 */
final class LocationService
{
    /** @return array<string,mixed>|null */
    public static function zip(string $zip): ?array
    {
        $zip = preg_replace('/\D/', '', $zip) ?? '';
        if (strlen($zip) === 9) {
            $zip = substr($zip, 0, 5);
        }
        if (strlen($zip) !== 5) {
            return null;
        }
        $row = App::instance()->one('SELECT * FROM us_zips WHERE zip = ?', [$zip]);
        if (!$row) {
            return null;
        }
        $row['is_service_area'] = (bool) $row['is_service_area'];
        $row['served'] = $row['is_service_area'];
        return $row;
    }

    /** @return array<int,array<string,mixed>> */
    public static function areas(): array
    {
        return array_map(static function (array $a): array {
            $a['cities'] = is_string($a['cities'] ?? null) ? (json_decode($a['cities'], true) ?: []) : ($a['cities'] ?? []);
            $a['is_primary'] = (bool) $a['is_primary'];
            return $a;
        }, App::instance()->all('SELECT * FROM service_areas ORDER BY sort, county'));
    }

    /** @return array<int,array<string,mixed>> City centroids for the service-area map. */
    public static function mapPoints(): array
    {
        return array_map(static fn (array $r): array => [
            'city' => (string) $r['city'],
            'county' => (string) $r['county'],
            'zip' => (string) $r['zip'],
            'lat' => (float) $r['lat'],
            'lng' => (float) $r['lng'],
            'zips' => (int) $r['zips'],
        ], App::instance()->all(
            'SELECT city, county, MIN(zip) AS zip, AVG(lat) AS lat, AVG(lng) AS lng, COUNT(*) AS zips
             FROM us_zips
             WHERE is_service_area = 1 AND lat IS NOT NULL AND lng IS NOT NULL
             GROUP BY city, county
             ORDER BY county, city'
        ));
    }

    /** @return array<int,array<string,mixed>> */
    public static function cities(?string $county = null): array
    {
        $sql = 'SELECT DISTINCT city, county FROM us_zips WHERE is_service_area = 1';
        $params = [];
        if ($county) {
            $sql .= ' AND county = ?';
            $params[] = $county;
        }
        $sql .= ' ORDER BY county, city';
        return App::instance()->all($sql, $params);
    }

    public static function servedCounty(string $county): bool
    {
        return (bool) App::instance()->value('SELECT 1 FROM service_areas WHERE county = ? LIMIT 1', [$county]);
    }

    /** US states for the address form; SOWI only operates in California. */
    public static function states(): array
    {
        return [
            ['code' => 'CA', 'name' => 'California'],
        ];
    }

    /** @return array<string,mixed> */
    public static function tree(): array
    {
        return [
            'state' => 'CA',
            'areas' => self::areas(),
            'cities' => self::cities(),
        ];
    }
}
