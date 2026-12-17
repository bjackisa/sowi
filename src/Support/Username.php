<?php
declare(strict_types=1);

namespace Sowi\Support;

use Sowi\App;

/**
 * System usernames, generated automatically for every customer.
 *
 * Format: <first-name><last-initial><4 digits>, lowercase ASCII, e.g.
 * "Nalwoga Sarah" → "nalwogas4821", "Ömer" → "omer7302". Customers without
 * a usable name get "office" + 6 digits. Usernames are unique, immutable and
 * safe to use as a cross-system identifier (URLs, other Jackisa systems).
 */
final class Username
{
    public static function generate(string $fullName): string
    {
        $parts = preg_split('/\s+/', self::ascii($fullName)) ?: [];
        $parts = array_values(array_filter(array_map(fn ($p) => preg_replace('/[^a-z]/', '', $p) ?? '', $parts)));
        $base = $parts ? substr($parts[0], 0, 12) . (isset($parts[1]) ? $parts[1][0] : '') : '';
        if (strlen($base) < 3) {
            $base = 'office';
        }
        $app = App::instance();
        for ($i = 0; $i < 25; $i++) {
            $digits = $base === 'office' ? 6 : ($i < 15 ? 4 : 6);
            $candidate = $base . str_pad((string) random_int(0, 10 ** $digits - 1), $digits, '0', STR_PAD_LEFT);
            if (!$app->value('SELECT 1 FROM users WHERE username = ?', [$candidate])) {
                return $candidate;
            }
        }
        return 'office' . strtolower(Ids::code(10));
    }

    public static function ascii(string $s): string
    {
        $s = mb_strtolower(trim($s));
        if (function_exists('transliterator_transliterate')) {
            $t = transliterator_transliterate('Any-Latin; Latin-ASCII', $s);
            if (is_string($t)) {
                return $t;
            }
        }
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        return is_string($t) ? strtolower($t) : $s;
    }

    public static function valid(string $u): bool
    {
        return (bool) preg_match('/^[a-z][a-z0-9]{3,30}$/', $u);
    }
}
