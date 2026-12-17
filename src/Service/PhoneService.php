<?php
declare(strict_types=1);

namespace Sowi\Service;

/** North American phone normalisation to E.164 (+1XXXXXXXXXX). */
final class PhoneService
{
    public static function e164(?string $number, string $country = 'US'): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $number) ?? '';
        if ($digits === '') {
            return null;
        }
        if ($country === 'US' || $country === 'CA') {
            if (strlen($digits) === 10) {
                return '+1' . $digits;
            }
            if (strlen($digits) === 11 && $digits[0] === '1') {
                return '+' . $digits;
            }
        }
        if (str_starts_with((string) $number, '+')) {
            return '+' . $digits;
        }
        return strlen($digits) >= 8 ? '+' . $digits : null;
    }

    public static function pretty(?string $e164): string
    {
        $digits = preg_replace('/\D/', '', (string) $e164) ?? '';
        if (strlen($digits) === 11 && $digits[0] === '1') {
            return '(' . substr($digits, 1, 3) . ') ' . substr($digits, 4, 3) . '-' . substr($digits, 7, 4);
        }
        if (strlen($digits) === 10) {
            return '(' . substr($digits, 0, 3) . ') ' . substr($digits, 3, 3) . '-' . substr($digits, 6, 4);
        }
        return (string) $e164;
    }

    public static function valid(?string $number): bool
    {
        $digits = preg_replace('/\D/', '', (string) $number) ?? '';
        return strlen($digits) === 10 || (strlen($digits) === 11 && $digits[0] === '1');
    }

    /** wa.me needs the number without the plus. */
    public static function wa(?string $e164): string
    {
        return ltrim((string) $e164, '+');
    }
}
