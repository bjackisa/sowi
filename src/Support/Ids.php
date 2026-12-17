<?php
declare(strict_types=1);

namespace Sowi\Support;

use Sowi\App;

final class Ids
{
    public const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O/1/I

    public static function uuid(): string
    {
        $d = random_bytes(16);
        $d[6] = chr((ord($d[6]) & 0x0f) | 0x40);
        $d[8] = chr((ord($d[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4));
    }

    public static function token(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }

    public static function code(int $length): string
    {
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }
        return $out;
    }

    /** Human order reference, e.g. SOWI-7KQ4M2 (unique). */
    public static function orderRef(): string
    {
        return self::ref('SOWI', 'orders');
    }

    /**
     * Unique human reference for any table with a `ref` column:
     * SOWI- orders · BK- service bookings · SL- sell-to-us requests · RQ- quote requests.
     */
    public static function ref(string $prefix, string $table): string
    {
        do {
            $ref = $prefix . '-' . self::code(6);
        } while (App::instance()->value("SELECT 1 FROM `$table` WHERE ref = ?", [$ref]));
        return $ref;
    }

    /** JPesa merchant transaction ref: same shape as the hub's LIC-… / jackisa.com's PT-… */
    public static function merchantRef(string $orderRef): string
    {
        return 'SOWI-' . preg_replace('/[^A-Z0-9]/', '', strtoupper($orderRef)) . '-' . strtoupper(bin2hex(random_bytes(4)));
    }
}
