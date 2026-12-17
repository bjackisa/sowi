<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;

/** Key/value business settings stored as JSON in `settings`. */
final class Settings
{
    /** @var array<string,mixed>|null */
    private static ?array $cache = null;

    public static function get(string $key, mixed $default = null): mixed
    {
        self::load();
        return array_key_exists($key, self::$cache) ? self::$cache[$key] : $default;
    }

    public static function int(string $key, int $default = 0): int
    {
        return (int) self::get($key, $default);
    }

    public static function bool(string $key, bool $default = false): bool
    {
        return (bool) self::get($key, $default);
    }

    /** @return array<string,mixed> */
    public static function all(): array
    {
        self::load();
        return self::$cache;
    }

    public static function set(string $key, mixed $value): void
    {
        App::instance()->run(
            'INSERT INTO settings (`key`, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [$key, json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]
        );
        self::$cache = null;
    }

    private static function load(): void
    {
        if (self::$cache !== null) {
            return;
        }
        self::$cache = [];
        foreach (App::instance()->all('SELECT `key`, value FROM settings') as $row) {
            self::$cache[$row['key']] = json_decode((string) $row['value'], true);
        }
    }
}
