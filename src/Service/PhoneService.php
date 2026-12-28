<?php
declare(strict_types=1);

namespace Sowi\Service;

/**
 * International phone normalisation to E.164.
 *
 * Accepts +country-code numbers, 00-prefixed numbers, and common local forms.
 * Local numbers resolve against the business country; Uganda's 0-prefix and
 * 9-digit mobile forms are handled because SOWI operates there as well as in
 * the US.
 */
final class PhoneService
{
    /** ITU country calling codes. */
    private const CODES = [
        1, 7, 20, 27, 30, 31, 32, 33, 34, 36, 39, 40, 41, 43, 44, 45, 46, 47, 48, 49,
        51, 52, 53, 54, 55, 56, 57, 58, 60, 61, 62, 63, 64, 65, 66, 81, 82, 84, 86,
        90, 91, 92, 93, 94, 95, 98,
        211, 212, 213, 216, 218, 220, 221, 222, 223, 224, 225, 226, 227, 228, 229,
        230, 231, 232, 233, 234, 235, 236, 237, 238, 239, 240, 241, 242, 243, 244,
        245, 246, 247, 248, 249, 250, 251, 252, 253, 254, 255, 256, 257, 258, 260,
        261, 262, 263, 264, 265, 266, 267, 268, 269, 290, 291, 297, 298, 299,
        350, 351, 352, 353, 354, 355, 356, 357, 358, 359, 370, 371, 372, 373, 374,
        375, 376, 377, 378, 379, 380, 381, 382, 383, 385, 386, 387, 389, 420, 421,
        423, 500, 501, 502, 503, 504, 505, 506, 507, 508, 509, 590, 591, 592, 593,
        594, 595, 596, 597, 598, 599, 670, 672, 673, 674, 675, 676, 677, 678, 679,
        680, 681, 682, 683, 685, 686, 687, 688, 689, 690, 691, 692, 850, 852, 853,
        855, 856, 880, 886, 960, 961, 962, 963, 964, 965, 966, 967, 968, 970, 971,
        972, 973, 974, 975, 976, 977, 992, 993, 994, 995, 996, 998,
    ];

    /**
     * Plausible national-number lengths for no-plus detection. Codes not
     * listed use 6-12; explicit + numbers only need a known country code.
     */
    private const LENGTHS = [
        1 => [10, 10], 7 => [10, 10], 20 => [10, 10], 27 => [9, 9], 30 => [10, 10],
        31 => [9, 9], 32 => [8, 9], 33 => [9, 9], 34 => [9, 9], 36 => [9, 9],
        39 => [6, 11], 40 => [9, 9], 41 => [9, 9], 43 => [4, 13], 44 => [10, 10],
        45 => [8, 8], 46 => [7, 13], 47 => [8, 8], 48 => [9, 9], 49 => [4, 11],
        51 => [9, 9], 52 => [10, 10], 53 => [8, 8], 54 => [10, 10], 55 => [10, 11],
        56 => [9, 9], 57 => [10, 10], 58 => [10, 10], 60 => [9, 9], 61 => [9, 9],
        62 => [9, 12], 63 => [10, 10], 64 => [8, 10], 65 => [8, 8], 66 => [9, 9],
        81 => [10, 10], 82 => [9, 10], 84 => [9, 9], 86 => [11, 11], 90 => [10, 10],
        91 => [10, 10], 92 => [10, 10], 93 => [9, 9], 94 => [9, 9], 95 => [7, 10],
        98 => [10, 10],
        211 => [9, 9], 212 => [9, 9], 213 => [9, 9], 216 => [8, 8], 218 => [9, 9],
        220 => [7, 7], 221 => [9, 9], 222 => [8, 8], 223 => [8, 8], 224 => [9, 9],
        225 => [10, 10], 226 => [8, 8], 227 => [8, 8], 228 => [8, 8], 229 => [8, 8],
        230 => [8, 8], 231 => [8, 8], 232 => [8, 8], 233 => [9, 9], 234 => [10, 10],
        235 => [8, 8], 236 => [8, 8], 237 => [9, 9], 238 => [7, 7], 239 => [7, 7],
        240 => [9, 9], 241 => [8, 8], 242 => [9, 9], 243 => [9, 9], 244 => [9, 9],
        245 => [7, 7], 246 => [7, 7], 247 => [7, 7], 248 => [7, 7], 249 => [9, 9],
        250 => [9, 9], 251 => [9, 9], 252 => [8, 9], 253 => [8, 8], 254 => [9, 9],
        255 => [9, 9], 256 => [9, 9], 257 => [8, 8], 258 => [9, 9], 260 => [9, 9],
        261 => [9, 9], 262 => [9, 9], 263 => [9, 9], 264 => [9, 9], 265 => [9, 9],
        266 => [8, 8], 267 => [8, 8], 268 => [8, 8], 269 => [7, 7], 290 => [4, 5],
        291 => [7, 7], 297 => [7, 7], 298 => [6, 6], 299 => [6, 6],
        350 => [8, 8], 351 => [9, 9], 352 => [9, 9], 353 => [7, 9], 354 => [7, 9],
        355 => [9, 9], 356 => [8, 8], 357 => [8, 8], 358 => [5, 12], 359 => [8, 9],
        370 => [8, 8], 371 => [8, 8], 372 => [7, 8], 373 => [8, 8], 374 => [8, 8],
        375 => [9, 9], 376 => [6, 6], 377 => [8, 9], 378 => [8, 10], 379 => [8, 10],
        380 => [9, 9], 381 => [8, 9], 382 => [8, 8], 383 => [8, 8], 385 => [8, 9],
        386 => [8, 8], 387 => [8, 8], 389 => [8, 8], 420 => [9, 9], 421 => [9, 9],
        423 => [7, 7], 500 => [5, 5], 501 => [7, 7], 502 => [8, 8], 503 => [8, 8],
        504 => [8, 8], 505 => [8, 8], 506 => [8, 8], 507 => [7, 8], 508 => [6, 6],
        509 => [8, 8], 590 => [9, 9], 591 => [8, 8], 592 => [7, 7], 593 => [8, 9],
        594 => [9, 9], 595 => [9, 9], 596 => [9, 9], 597 => [6, 7], 598 => [8, 8],
        599 => [7, 8], 670 => [7, 8], 672 => [6, 6], 673 => [7, 7], 674 => [7, 7],
        675 => [7, 8], 676 => [5, 7], 677 => [5, 7], 678 => [5, 7], 679 => [7, 7],
        680 => [7, 7], 681 => [6, 6], 682 => [5, 5], 683 => [4, 4], 685 => [5, 7],
        686 => [5, 8], 687 => [6, 6], 688 => [5, 6], 689 => [8, 8], 690 => [4, 7],
        691 => [7, 7], 692 => [7, 7], 850 => [10, 10], 852 => [8, 8], 853 => [8, 8],
        855 => [8, 9], 856 => [8, 10], 880 => [10, 10], 886 => [9, 9],
        960 => [7, 7], 961 => [7, 8], 962 => [9, 9], 963 => [9, 9], 964 => [10, 10],
        965 => [8, 8], 966 => [9, 9], 967 => [9, 9], 968 => [8, 8], 970 => [9, 9],
        971 => [9, 9], 972 => [9, 9], 973 => [8, 8], 974 => [8, 8], 975 => [8, 8],
        976 => [8, 8], 977 => [10, 10], 992 => [9, 9], 993 => [8, 8], 994 => [9, 9],
        995 => [9, 9], 996 => [9, 9], 998 => [9, 9],
    ];

    private const ISO = [
        '1' => 'US', '7' => 'RU', '20' => 'EG', '27' => 'ZA', '30' => 'GR', '31' => 'NL',
        '32' => 'BE', '33' => 'FR', '34' => 'ES', '36' => 'HU', '39' => 'IT', '40' => 'RO',
        '41' => 'CH', '43' => 'AT', '44' => 'GB', '45' => 'DK', '46' => 'SE', '47' => 'NO',
        '48' => 'PL', '49' => 'DE', '51' => 'PE', '52' => 'MX', '53' => 'CU', '54' => 'AR',
        '55' => 'BR', '56' => 'CL', '57' => 'CO', '58' => 'VE', '60' => 'MY', '61' => 'AU',
        '62' => 'ID', '63' => 'PH', '64' => 'NZ', '65' => 'SG', '66' => 'TH', '81' => 'JP',
        '82' => 'KR', '84' => 'VN', '86' => 'CN', '90' => 'TR', '91' => 'IN', '92' => 'PK',
        '93' => 'AF', '94' => 'LK', '95' => 'MM', '98' => 'IR',
        '211' => 'SS', '212' => 'MA', '213' => 'DZ', '216' => 'TN', '218' => 'LY',
        '220' => 'GM', '221' => 'SN', '222' => 'MR', '223' => 'ML', '224' => 'GN',
        '225' => 'CI', '226' => 'BF', '227' => 'NE', '228' => 'TG', '229' => 'BJ',
        '230' => 'MU', '231' => 'LR', '232' => 'SL', '233' => 'GH', '234' => 'NG',
        '235' => 'TD', '236' => 'CF', '237' => 'CM', '238' => 'CV', '239' => 'ST',
        '240' => 'GQ', '241' => 'GA', '242' => 'CG', '243' => 'CD', '244' => 'AO',
        '245' => 'GW', '246' => 'IO', '247' => 'AC', '248' => 'SC', '249' => 'SD',
        '250' => 'RW', '251' => 'ET', '252' => 'SO', '253' => 'DJ', '254' => 'KE',
        '255' => 'TZ', '256' => 'UG', '257' => 'BI', '258' => 'MZ', '260' => 'ZM',
        '261' => 'MG', '262' => 'RE', '263' => 'ZW', '264' => 'NA', '265' => 'MW',
        '266' => 'LS', '267' => 'BW', '268' => 'SZ', '269' => 'KM', '290' => 'SH',
        '291' => 'ER', '297' => 'AW', '298' => 'FO', '299' => 'GL',
        '350' => 'GI', '351' => 'PT', '352' => 'LU', '353' => 'IE', '354' => 'IS',
        '355' => 'AL', '356' => 'MT', '357' => 'CY', '358' => 'FI', '359' => 'BG',
        '370' => 'LT', '371' => 'LV', '372' => 'EE', '373' => 'MD', '374' => 'AM',
        '375' => 'BY', '376' => 'AD', '377' => 'MC', '378' => 'SM', '379' => 'VA',
        '380' => 'UA', '381' => 'RS', '382' => 'ME', '383' => 'XK', '385' => 'HR',
        '386' => 'SI', '387' => 'BA', '389' => 'MK', '420' => 'CZ', '421' => 'SK',
        '423' => 'LI', '500' => 'FK', '501' => 'BZ', '502' => 'GT', '503' => 'SV',
        '504' => 'HN', '505' => 'NI', '506' => 'CR', '507' => 'PA', '508' => 'PM',
        '509' => 'HT', '590' => 'GP', '591' => 'BO', '592' => 'GY', '593' => 'EC',
        '594' => 'GF', '595' => 'PY', '596' => 'MQ', '597' => 'SR', '598' => 'UY',
        '599' => 'CW', '670' => 'TL', '672' => 'NF', '673' => 'BN', '674' => 'NR',
        '675' => 'PG', '676' => 'TO', '677' => 'SB', '678' => 'VU', '679' => 'FJ',
        '680' => 'PW', '681' => 'WF', '682' => 'CK', '683' => 'NU', '685' => 'WS',
        '686' => 'KI', '687' => 'NC', '688' => 'TV', '689' => 'PF', '690' => 'TK',
        '691' => 'FM', '692' => 'MH', '850' => 'KP', '852' => 'HK', '853' => 'MO',
        '855' => 'KH', '856' => 'LA', '880' => 'BD', '886' => 'TW', '960' => 'MV',
        '961' => 'LB', '962' => 'JO', '963' => 'SY', '964' => 'IQ', '965' => 'KW',
        '966' => 'SA', '967' => 'YE', '968' => 'OM', '970' => 'PS', '971' => 'AE',
        '972' => 'IL', '973' => 'BH', '974' => 'QA', '975' => 'BT', '976' => 'MN',
        '977' => 'NP', '992' => 'TJ', '993' => 'TM', '994' => 'AZ', '995' => 'GE',
        '996' => 'KG', '998' => 'UZ',
    ];

    /** Reverse map for the local/default country. */
    private const DIAL = [
        'US' => '1', 'CA' => '1', 'UG' => '256', 'GB' => '44', 'KE' => '254',
        'TZ' => '255', 'RW' => '250', 'BI' => '257', 'SS' => '211', 'SD' => '249',
        'NG' => '234', 'ZA' => '27', 'AE' => '971', 'SA' => '966', 'IN' => '91',
        'CN' => '86', 'AU' => '61', 'NZ' => '64', 'DE' => '49', 'FR' => '33',
        'IT' => '39', 'ES' => '34', 'NL' => '31', 'BE' => '32', 'CH' => '41',
        'SE' => '46', 'NO' => '47', 'DK' => '45', 'IE' => '353', 'PT' => '351',
        'BR' => '55', 'MX' => '52', 'AR' => '54', 'JP' => '81', 'KR' => '82',
        'SG' => '65', 'MY' => '60', 'ID' => '62', 'PH' => '63', 'TH' => '66',
        'VN' => '84', 'PK' => '92', 'BD' => '880', 'TR' => '90', 'RU' => '7',
    ];

    /** @var array<int,string>|null */
    private static ?array $codesByLength = null;

    public static function e164(?string $number, ?string $country = null): ?string
    {
        $raw = trim((string) $number);
        if ($raw === '') {
            return null;
        }
        $country = strtoupper($country ?: self::defaultCountry());
        $digits = preg_replace('/\D/', '', $raw) ?? '';
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($raw, '+')) {
            return self::build($digits, false);
        }
        if (str_starts_with($digits, '00')) {
            return self::build(substr($digits, 2), false);
        }

        if (str_starts_with($digits, '0')) {
            $local = ($country === 'US' || $country === 'CA') ? 'UG' : $country;
            return self::build(self::dial($local) . ltrim($digits, '0'), true);
        }

        if ($country === 'US' || $country === 'CA') {
            if (strlen($digits) === 10) {
                return self::build('1' . $digits, true);
            }
            if (strlen($digits) === 11 && $digits[0] === '1') {
                return self::build($digits, true);
            }
        }
        if (strlen($digits) === 9 && $digits[0] === '7') {
            // Ugandan mobile local form without the leading zero.
            return self::build('256' . $digits, true);
        }

        // No plus: accept a number that already starts with a known country
        // code and a plausible national length, e.g. 256742459007.
        if (self::detect($digits, true) !== null) {
            return self::build($digits, true);
        }

        return self::build(self::dial($country) . $digits, true);
    }

    public static function valid(?string $number): bool
    {
        return self::e164($number) !== null;
    }

    public static function pretty(?string $e164): string
    {
        $value = (string) $e164;
        $digits = preg_replace('/\D/', '', $value) ?? '';
        if ($digits === '') {
            return $value;
        }
        $code = self::detect($digits, false);
        if ($code === null) {
            return $value;
        }
        $national = substr($digits, strlen($code));
        if ($code === '1' && strlen($national) === 10) {
            return '+1 (' . substr($national, 0, 3) . ') ' . substr($national, 3, 3) . '-' . substr($national, 6);
        }
        if ($code === '256' && strlen($national) === 9) {
            return '+256 ' . substr($national, 0, 3) . ' ' . substr($national, 3, 3) . ' ' . substr($national, 6);
        }
        $groups = trim(chunk_split($national, 3, ' '));
        return '+' . $code . ($groups !== '' ? ' ' . $groups : '');
    }

    /** wa.me needs the number without the plus. */
    public static function wa(?string $e164): string
    {
        return ltrim((string) $e164, '+');
    }

    public static function countryOf(?string $e164): string
    {
        $digits = preg_replace('/\D/', '', (string) $e164) ?? '';
        $code = $digits !== '' ? self::detect($digits, false) : null;
        return $code !== null ? (self::ISO[$code] ?? '') : '';
    }

    public static function defaultCountry(): string
    {
        try {
            $country = strtoupper(trim((string) Settings::get('business.country', '')));
        } catch (\Throwable) {
            $country = '';
        }
        return $country !== '' ? $country : 'US';
    }

    private static function dial(string $country): string
    {
        return self::DIAL[strtoupper($country)] ?? '1';
    }

    private static function build(string $digits, bool $strict): ?string
    {
        $code = self::detect($digits, $strict);
        if ($code === null) {
            return null;
        }
        $national = substr($digits, strlen($code));
        if ($national !== '' && $national[0] === '0') {
            $national = ltrim($national, '0');
            if ($national === '') {
                return null;
            }
            $digits = $code . $national;
        }
        $length = strlen($digits);
        if ($length < 8 || $length > 15) {
            return null;
        }
        return '+' . $digits;
    }

    private static function detect(string $digits, bool $strict): ?string
    {
        foreach (self::codes() as $code) {
            if (!str_starts_with($digits, $code)) {
                continue;
            }
            $national = strlen($digits) - strlen($code);
            if ($strict) {
                [$min, $max] = self::LENGTHS[(int) $code] ?? [6, 12];
                if ($national < $min || $national > $max) {
                    continue;
                }
            } elseif ($national < 4 || $national > 13) {
                continue;
            }
            return $code;
        }
        return null;
    }

    /** @return array<int,string> */
    private static function codes(): array
    {
        if (self::$codesByLength === null) {
            $codes = array_map('strval', self::CODES);
            usort($codes, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
            self::$codesByLength = $codes;
        }
        return self::$codesByLength;
    }
}
