<?php

declare(strict_types=1);

namespace App\Libraries\Payroll;

use App\Libraries\Money;

/**
 * Perhitungan upah lembur yang dapat dikonfigurasi perusahaan melalui `payroll_settings`:
 * - Mode PP35_FORMULA (default): (upah_tetap / pembagi) × pengali jam (default PP 35/2021: 1,5×/2× hari kerja; 2×/3×/4× libur).
 * - Mode FLAT_HOURLY: tarif rupiah tetap per jam (hari kerja & hari libur terpisah).
 */
final class OvertimeCalculator
{
    /**
     * @param list<array{hours: string|int|float, day_type: string}> $records
     * @param array<string, mixed>                                   $config  Opsional override dari payroll_settings
     *
     * @return array{mode: string, hourly_rate: string, total_hours: string, total_amount: string, breakdown: list<array<string, string>>}
     */
    public static function calculate(
        string $fixedMonthlyWage,
        array $records,
        int $divisor = 173,
        int $roundingUnit = 1,
        array $config = [],
    ): array {
        $mode          = strtoupper((string) ($config['overtime_mode'] ?? 'PP35_FORMULA'));
        $flatWorkday   = Money::max(Money::of((string) ($config['overtime_flat_rate_workday'] ?? '0')), '0');
        $flatHoliday   = Money::max(Money::of((string) ($config['overtime_flat_rate_holiday'] ?? '0')), '0');
        $multWdFirst   = Money::max(Money::of((string) ($config['overtime_mult_workday_first'] ?? '1.5')), '0');
        $multWdNext    = Money::max(Money::of((string) ($config['overtime_mult_workday_next'] ?? '2')), '0');
        $multHol18     = Money::max(Money::of((string) ($config['overtime_mult_holiday_1_8'] ?? '2')), '0');
        $multHol9      = Money::max(Money::of((string) ($config['overtime_mult_holiday_9'] ?? '3')), '0');
        $multHol10Plus = Money::max(Money::of((string) ($config['overtime_mult_holiday_10_plus'] ?? '4')), '0');

        $hourly = in_array($mode, ['FLAT_HOURLY', 'FLAT_PER_DAY'], true)
            ? $flatWorkday
            : Money::div(Money::of($fixedMonthlyWage), (string) max(1, $divisor));

        $totalHours  = '0';
        $totalAmount = '0';
        $breakdown   = [];

        foreach ($records as $rec) {
            $hours   = Money::max(Money::of((string) $rec['hours']), '0');
            $dayType = strtoupper((string) $rec['day_type']);

            if ($mode === 'FLAT_PER_DAY') {
                $rate  = $dayType === 'WORKDAY' ? $flatWorkday : $flatHoliday;
                $units = Money::cmp($hours, '0') > 0 ? '1' : '0';
                $amt   = Money::cmp($hours, '0') > 0 ? Money::round($rate, $roundingUnit) : '0.00';
            } elseif ($mode === 'FLAT_HOURLY') {
                $rate  = $dayType === 'WORKDAY' ? $flatWorkday : $flatHoliday;
                $units = $hours;
                $amt   = Money::round(Money::mul($hours, $rate), $roundingUnit);
            } else {
                $units = self::weightedUnits($hours, $dayType, $multWdFirst, $multWdNext, $multHol18, $multHol9, $multHol10Plus);
                $amt   = Money::round(Money::mul($units, $hourly), $roundingUnit);
            }

            $totalHours  = Money::add($totalHours, $hours);
            $totalAmount = Money::add($totalAmount, $amt);

            $breakdown[] = [
                'day_type'       => $dayType,
                'hours'          => Money::toDb($hours),
                'weighted_units' => Money::toDb($units),
                'amount'         => $amt,
            ];
        }

        return [
            'mode'         => $mode,
            'hourly_rate'  => Money::toDb($hourly),
            'total_hours'  => Money::toDb($totalHours),
            'total_amount' => Money::toDb($totalAmount),
            'breakdown'    => $breakdown,
        ];
    }

    private static function weightedUnits(
        string $hours,
        string $dayType,
        string $wdFirst,
        string $wdNext,
        string $hol18,
        string $hol9,
        string $hol10Plus,
    ): string {
        if (Money::cmp($hours, '0') <= 0) {
            return '0';
        }

        if ($dayType === 'WORKDAY') {
            $first = Money::min($hours, '1');
            $rest  = Money::max(Money::sub($hours, '1'), '0');

            return Money::add(Money::mul($first, $wdFirst), Money::mul($rest, $wdNext));
        }

        $tier1 = Money::min($hours, '8');
        $rem1  = Money::max(Money::sub($hours, '8'), '0');
        $tier2 = Money::min($rem1, '1');
        $tier3 = Money::max(Money::sub($rem1, '1'), '0');

        return Money::add(
            Money::add(Money::mul($tier1, $hol18), Money::mul($tier2, $hol9)),
            Money::mul($tier3, $hol10Plus),
        );
    }
}
