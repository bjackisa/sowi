<?php
declare(strict_types=1);

namespace Sowi\Support;

/** Phone helpers used by the generic resource explorer. */
final class Phone
{
    public static function e164(?string $number, string $country = 'US'): ?string
    {
        return \Sowi\Service\PhoneService::e164($number, $country);
    }

    public static function countryOf(?string $e164): string
    {
        $digits = preg_replace('/\D/', '', (string) $e164) ?? '';
        return str_starts_with($digits, '1') ? 'US' : '';
    }

    public static function pretty(?string $e164): string
    {
        return \Sowi\Service\PhoneService::pretty($e164);
    }
}
