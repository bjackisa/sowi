<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;

/** IP to country, region and city with a local cache. No raw IP is stored. */
final class GeoIpService
{
    public static function enrich(string $ip, string $ipHash): void
    {
        $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        if ($ipHash === '' || filter_var($ip, FILTER_VALIDATE_IP, $flags) === false) {
            return;
        }
        $app = App::instance();
        $cached = $app->one('SELECT * FROM geo_ip_cache WHERE ip_hash = ? AND expires_at > NOW()', [$ipHash]);
        if ($cached !== null) {
            if ((string) $cached['status'] === 'ok') {
                self::apply($ipHash, $cached);
            }
            return;
        }

        $data = self::fetch($ip);
        if ($data === null) {
            $app->run(
                "INSERT INTO geo_ip_cache (ip_hash, status, expires_at) VALUES (?, 'failed', DATE_ADD(NOW(), INTERVAL 1 DAY))
                 ON DUPLICATE KEY UPDATE status = VALUES(status), expires_at = VALUES(expires_at)",
                [$ipHash]
            );
            return;
        }
        $app->run(
            "INSERT INTO geo_ip_cache (ip_hash, country, country_name, region, city, isp, status, expires_at)
             VALUES (?,?,?,?,?,?, 'ok', DATE_ADD(NOW(), INTERVAL 30 DAY))
             ON DUPLICATE KEY UPDATE country = VALUES(country), country_name = VALUES(country_name), region = VALUES(region),
                city = VALUES(city), isp = VALUES(isp), status = 'ok', expires_at = VALUES(expires_at)",
            [$ipHash, $data['country'], $data['country_name'], $data['region'], $data['city'], $data['isp']]
        );
        self::apply($ipHash, $data);
    }

    /** @param array<string,mixed> $data */
    private static function apply(string $ipHash, array $data): void
    {
        App::instance()->run(
            'UPDATE traffic_pageviews SET country = ?, country_name = ?, region = ?, city = ?
             WHERE ip_hash = ? AND (country IS NULL OR city IS NULL)',
            [
                ($data['country'] ?? '') !== '' ? strtoupper((string) $data['country']) : null,
                ($data['country_name'] ?? '') !== '' ? (string) $data['country_name'] : null,
                ($data['region'] ?? '') !== '' ? (string) $data['region'] : null,
                ($data['city'] ?? '') !== '' ? (string) $data['city'] : null,
                $ipHash,
            ]
        );
    }

    /** @return array{country:string,country_name:string,region:string,city:string,isp:string}|null */
    private static function fetch(string $ip): ?array
    {
        $json = self::getJson('https://ipwho.is/' . rawurlencode($ip) . '?fields=success,country,country_code,region,city,connection');
        if (is_array($json) && !empty($json['success'])) {
            $connection = is_array($json['connection'] ?? null) ? $json['connection'] : [];
            return [
                'country' => strtoupper((string) ($json['country_code'] ?? '')),
                'country_name' => (string) ($json['country'] ?? ''),
                'region' => (string) ($json['region'] ?? ''),
                'city' => (string) ($json['city'] ?? ''),
                'isp' => (string) ($connection['isp'] ?? ''),
            ];
        }
        $json = self::getJson('https://ipapi.co/' . rawurlencode($ip) . '/json/');
        if (is_array($json) && empty($json['error'])) {
            return [
                'country' => strtoupper((string) ($json['country_code'] ?? '')),
                'country_name' => (string) ($json['country_name'] ?? ''),
                'region' => (string) ($json['region'] ?? ''),
                'city' => (string) ($json['city'] ?? ''),
                'isp' => (string) ($json['org'] ?? ''),
            ];
        }
        return null;
    }

    /** @return array<string,mixed>|null */
    private static function getJson(string $url): ?array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 3,
            CURLOPT_USERAGENT => 'SOWIHomeCare/1.0',
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (!is_string($body) || $status !== 200) {
            return null;
        }
        $json = json_decode($body, true);
        return is_array($json) ? $json : null;
    }
}
