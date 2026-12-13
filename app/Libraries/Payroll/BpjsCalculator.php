<?php

declare(strict_types=1);

namespace App\Libraries\Payroll;

use App\Libraries\Money;

/**
 * Perhitungan BPJS Kesehatan & Ketenagakerjaan (JHT, JP, JKK, JKM) dari parameter ber-versi `bpjs_rates`.
 * Tidak ada tarif yang di-hardcode di kode (antislop.md §4).
 */
final class BpjsCalculator
{
    /**
     * @param string                                      $bpjsBase     Dasar upah BPJS (gaji pokok + tunjangan tetap)
     * @param string                                      $jkkRiskClass % JKK sesuai kelas risiko karyawan (mis. '0.24')
     * @param array<string, array<string, mixed>>         $rates        Map program => baris bpjs_rates
     * @param int                                         $roundingUnit Kelipatan pembulatan rupiah
     *
     * @return array<string, string>
     */
    public static function calculate(string $bpjsBase, string $jkkRiskClass, array $rates, int $roundingUnit = 1): array
    {
        $base = Money::max(Money::of($bpjsBase), '0');

        $kesRate = $rates['KES'] ?? null;
        $jhtRate = $rates['JHT'] ?? null;
        $jpRate  = $rates['JP'] ?? null;
        $jkkRate = $rates['JKK'] ?? null;
        $jkmRate = $rates['JKM'] ?? null;

        $kesBase = ($kesRate !== null && $kesRate['wage_cap'] !== null)
            ? Money::min($base, Money::of((string) $kesRate['wage_cap']))
            : $base;

        $jpBase = ($jpRate !== null && $jpRate['wage_cap'] !== null)
            ? Money::min($base, Money::of((string) $jpRate['wage_cap']))
            : $base;

        $kesEmp = $kesRate ? Money::round(Money::pct($kesBase, (string) $kesRate['employee_pct']), $roundingUnit) : '0.00';
        $kesEr  = $kesRate ? Money::round(Money::pct($kesBase, (string) $kesRate['employer_pct']), $roundingUnit) : '0.00';

        $jhtEmp = $jhtRate ? Money::round(Money::pct($base, (string) $jhtRate['employee_pct']), $roundingUnit) : '0.00';
        $jhtEr  = $jhtRate ? Money::round(Money::pct($base, (string) $jhtRate['employer_pct']), $roundingUnit) : '0.00';

        $jpEmp  = $jpRate ? Money::round(Money::pct($jpBase, (string) $jpRate['employee_pct']), $roundingUnit) : '0.00';
        $jpEr   = $jpRate ? Money::round(Money::pct($jpBase, (string) $jpRate['employer_pct']), $roundingUnit) : '0.00';

        $jkkPct = Money::cmp(Money::of($jkkRiskClass), '0') > 0
            ? $jkkRiskClass
            : (string) ($jkkRate['employer_pct'] ?? '0');
        $jkkEr  = Money::round(Money::pct($base, $jkkPct), $roundingUnit);

        $jkmEr  = $jkmRate ? Money::round(Money::pct($base, (string) $jkmRate['employer_pct']), $roundingUnit) : '0.00';

        $employeeTotal = Money::toDb(Money::add(Money::add($kesEmp, $jhtEmp), $jpEmp));
        $employerTaxable = Money::toDb(Money::add(Money::add($kesEr, $jkkEr), $jkmEr));

        return [
            'bpjs_base'              => Money::toDb($base),
            'kes_base'               => Money::toDb($kesBase),
            'jp_base'                => Money::toDb($jpBase),
            'bpjs_kes_employee'      => $kesEmp,
            'bpjs_kes_employer'      => $kesEr,
            'jht_employee'           => $jhtEmp,
            'jht_employer'           => $jhtEr,
            'jp_employee'            => $jpEmp,
            'jp_employer'            => $jpEr,
            'jkk_employer'           => $jkkEr,
            'jkm_employer'           => $jkmEr,
            'employee_total'         => $employeeTotal,
            'employer_taxable_total' => $employerTaxable,
        ];
    }
}
