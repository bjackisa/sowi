<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;

/**
 * Deterministic care pricing for the East Bay.
 *
 * A quote is the first two weeks of care plus any one-time add-ons, with the
 * deposit due to start. Hourly care is rated per visit and per week; weekend
 * and after-hours visits carry the configured multiplier. California home care
 * services are exempt from sales tax, so tax is charged only on taxable goods
 * such as a safety or supplies kit, at the county goods rate.
 */
final class PricingService
{
    public const FREQUENCIES = [
        'one_time' => 'One visit',
        'weekly'   => 'Weekly',
        'biweekly' => 'Every other week',
        'monthly'  => 'Monthly',
        'daily'    => 'Daily',
        'live_in'  => 'Live-in',
    ];

    /**
     * @param array<string,mixed> $in
     * @return array<string,mixed>
     */
    public static function quote(array $in): array
    {
        $app = App::instance();
        $service = CatalogService::service((string) ($in['service_code'] ?? ''));
        if (!$service) {
            throw new \InvalidArgumentException('Unknown care service.');
        }
        $frequency = (string) ($in['frequency'] ?? 'weekly');
        if (!isset(self::FREQUENCIES[$frequency])) {
            $frequency = 'weekly';
        }
        $hours = (float) ($in['hours_per_visit'] ?? $service['min_hours']);
        $hours = max((float) $service['min_hours'], min((float) $service['max_hours'], $hours));
        $visits = self::visitsPerWeek($frequency, (int) ($in['visits_per_week'] ?? 5));
        $county = (string) ($in['county'] ?? 'Alameda');
        $startTime = (string) ($in['start_time'] ?? '09:00');
        $startDate = (string) ($in['start_date'] ?? date('Y-m-d'));
        $days = array_filter(array_map('intval', explode(',', (string) ($in['days_of_week'] ?? ''))));

        $baseRate = (int) $service['base_rate_cents'];
        $multiplier = 1.0;
        $afterHours = self::isAfterHours($startTime);
        $weekend = self::isWeekend($startDate, $days);
        if ($afterHours) {
            $multiplier = max($multiplier, (float) Settings::get('pricing.after_hours_multiplier', 1.15));
        }
        if ($weekend) {
            $multiplier = max($multiplier, (float) Settings::get('pricing.weekend_multiplier', 1.10));
        }
        $rate = (int) round($baseRate * $multiplier);

        $lines = [];
        $requiresAssessment = $frequency === 'live_in' || ($service['unit'] === 'package' && $baseRate === 0);

        if ($service['unit'] === 'hour') {
            $weeklyHours = round($hours * $visits, 2);
            $weeklyCents = (int) round($rate * $weeklyHours);
            if ($frequency === 'one_time') {
                $careCents = (int) round($rate * $hours);
                $lines[] = self::line($service['name'] . ', ' . self::h($hours) . ' one-time visit', $hours, $rate, $careCents);
                $periodWeeks = 0;
            } else {
                $careCents = $weeklyCents * 2;
                $lines[] = self::line(
                    $service['name'] . ', ' . self::h($hours) . ' per visit, ' . $visits . ' visits a week, first two weeks',
                    round($weeklyHours * 2, 2), $rate, $careCents
                );
                $periodWeeks = 2;
            }
        } else {
            $weeklyHours = 0.0;
            $weeklyCents = (int) $baseRate;
            $careCents = (int) $baseRate;
            $lines[] = self::line($service['name'] . ', ' . ($service['unit'] === 'visit' ? 'single visit' : 'package'), 1, $baseRate, $careCents);
            $periodWeeks = 0;
        }

        $optionsTotal = 0;
        $taxableTotal = 0;
        foreach ((array) ($in['options'] ?? []) as $opt) {
            $code = is_array($opt) ? (string) ($opt['code'] ?? '') : (string) $opt;
            $qty = is_array($opt) ? max(1, (int) ($opt['qty'] ?? 1)) : 1;
            $row = $app->one('SELECT * FROM service_options WHERE code = ? AND is_active = 1', [$code]);
            if (!$row) {
                continue;
            }
            $unitCents = (int) $row['price_cents'];
            $qtyForPrice = $row['unit'] === 'hour' ? $hours : $qty;
            $amount = (int) round($unitCents * $qtyForPrice);
            $optionsTotal += $amount;
            if ((int) $row['is_taxable'] === 1) {
                $taxableTotal += $amount;
            }
            $lines[] = self::line($row['name'], $qtyForPrice, $unitCents, $amount, (bool) $row['is_taxable']);
        }

        $subtotal = $careCents + $optionsTotal;
        $taxRateBps = self::goodsTaxRate($county);
        $tax = (int) round($taxableTotal * $taxRateBps / 10000);
        $total = $subtotal + $tax;

        $depositPercent = $frequency === 'one_time' ? 100 : (int) Settings::get('pricing.deposit_percent', 25);
        $deposit = $requiresAssessment ? 0 : (int) round($total * $depositPercent / 100);
        if ($frequency === 'one_time') {
            $deposit = $total;
        }

        return [
            'service' => $service,
            'frequency' => $frequency,
            'frequency_label' => self::FREQUENCIES[$frequency],
            'hours_per_visit' => $hours,
            'visits_per_week' => $visits,
            'weekly_hours' => $weeklyHours,
            'base_rate_cents' => $baseRate,
            'rate_cents' => $rate,
            'multiplier' => $multiplier,
            'after_hours' => $afterHours,
            'weekend' => $weekend,
            'county' => $county,
            'period_weeks' => $periodWeeks,
            'line_items' => $lines,
            'subtotal_cents' => $subtotal,
            'tax_rate_bps' => $taxRateBps,
            'tax_cents' => $tax,
            'taxable_cents' => $taxableTotal,
            'total_cents' => $total,
            'deposit_percent' => $depositPercent,
            'deposit_cents' => $deposit,
            'due_now_cents' => $deposit,
            'balance_cents' => $total - $deposit,
            'weekly_cents' => $frequency === 'one_time' ? $total : $weeklyCents + self::weeklyOptions((array) ($in['options'] ?? []), $hours),
            'four_week_cents' => $frequency === 'one_time' ? $total : ($weeklyCents * 4) + (self::weeklyOptions((array) ($in['options'] ?? []), $hours) * 4),
            'requires_assessment' => $requiresAssessment,
            'currency' => 'USD',
        ];
    }

    /** @param array<int,mixed> $options */
    private static function weeklyOptions(array $options, float $hours): int
    {
        $total = 0;
        foreach ($options as $opt) {
            $code = is_array($opt) ? (string) ($opt['code'] ?? '') : (string) $opt;
            $qty = is_array($opt) ? max(1, (int) ($opt['qty'] ?? 1)) : 1;
            $row = App::instance()->one('SELECT price_cents, unit FROM service_options WHERE code = ?', [$code]);
            if ($row) {
                $total += (int) round((int) $row['price_cents'] * ($row['unit'] === 'hour' ? $hours : $qty));
            }
        }
        return $total;
    }

    public static function visitsPerWeek(string $frequency, int $requested): int
    {
        return match ($frequency) {
            'one_time' => 1,
            'daily'    => 7,
            'live_in'  => 7,
            default    => max(1, min(7, $requested)),
        };
    }

    public static function isAfterHours(string $time): bool
    {
        $t = substr($time, 0, 5);
        return $t < '08:00' || $t >= '18:00';
    }

    /** @param array<int,int> $days */
    public static function isWeekend(string $date, array $days): bool
    {
        if (in_array(0, $days, true) || in_array(6, $days, true)) {
            return true;
        }
        $ts = strtotime($date);
        if ($ts === false) {
            return false;
        }
        return (int) date('w', $ts) === 0 || (int) date('w', $ts) === 6;
    }

    public static function goodsTaxRate(string $county): int
    {
        $rate = App::instance()->value(
            "SELECT rate_bps FROM tax_rates WHERE applies_to = 'goods' AND county = ? ORDER BY effective_from DESC LIMIT 1",
            [$county]
        );
        if ($rate === null) {
            $rate = App::instance()->value("SELECT rate_bps FROM tax_rates WHERE applies_to = 'goods' ORDER BY rate_bps DESC LIMIT 1");
        }
        return (int) ($rate ?? 0);
    }

    /** @return array<string,mixed> */
    private static function line(string $label, float $qty, int $unitCents, int $amountCents, bool $taxable = false): array
    {
        return [
            'label' => $label,
            'qty' => $qty,
            'unit_cents' => $unitCents,
            'amount_cents' => $amountCents,
            'taxable' => $taxable,
        ];
    }

    private static function h(float $hours): string
    {
        return rtrim(rtrim(number_format($hours, 2, '.', ''), '0'), '.') . ' h';
    }
}
