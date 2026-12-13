<?php

declare(strict_types=1);

namespace App\Libraries\Payroll;

use App\Libraries\Money;

/**
 * Perhitungan PPh 21:
 * - Jan–Nov: Tarif Efektif Bulanan (TER) sesuai kategori PTKP (PMK 168/2023).
 * - Desember / bulan resign: True-up progresif Pasal 17 UU HPP (database.md §3).
 * Mendukung skema GROSS, NET, dan GROSS_UP.
 */
final class Pph21Calculator
{
    /**
     * @param list<array{gross_from: string, gross_to: ?string, rate_pct: string}> $terRates
     *
     * @return array{method: string, rate_pct: string, tax: string}
     */
    public static function calculateTer(string $grossIncome, array $terRates, int $roundingUnit = 1): array
    {
        $gross = Money::max(Money::of($grossIncome), '0');
        $rate  = '0.000';

        foreach ($terRates as $layer) {
            $from = Money::of((string) $layer['gross_from']);
            $to   = $layer['gross_to'] === null ? null : Money::of((string) $layer['gross_to']);

            if (Money::cmp($gross, $from) >= 0 && ($to === null || Money::cmp($gross, $to) <= 0)) {
                $rate = (string) $layer['rate_pct'];
                break;
            }
        }

        $tax = Money::round(Money::pct($gross, $rate), $roundingUnit);

        return [
            'method'   => 'TER',
            'rate_pct' => $rate,
            'tax'      => $tax,
        ];
    }

    /**
     * True-up Desember / bulan keluar (database.md §3):
     *   Neto_setahun = Bruto_setahun − biaya_jabatan(5%, max 6jt) − (JHT+JP karyawan setahun)
     *   PKP = floor_to_thousand(max(0, Neto_setahun − PTKP))
     *   Pajak_setahun = progresif(PKP) [× (1 + surcharge) bila tanpa NPWP]
     *   PPh_Des = Pajak_setahun − Σ PPh Jan..Nov
     *
     * @param list<array{lower_bound: string, upper_bound: ?string, rate_pct: string}> $brackets
     *
     * @return array<string, string>
     */
    public static function calculateProgressiveTrueUp(
        string $annualGross,
        string $annualJhtJpEmployee,
        string $ptkpAnnual,
        string $ytdPph21Paid,
        bool $hasNpwp,
        array $brackets,
        string $biayaJabatanPct,
        string $biayaJabatanMaxYear,
        string $nonNpwpSurcharge,
        int $roundingUnit = 1,
    ): array {
        $gross       = Money::max(Money::of($annualGross), '0');
        $biayaJab    = Money::min(Money::pct($gross, $biayaJabatanPct), Money::of($biayaJabatanMaxYear));
        $neto        = Money::max(Money::sub(Money::sub($gross, $biayaJab), Money::of($annualJhtJpEmployee)), '0');
        $pkpRaw      = Money::max(Money::sub($neto, Money::of($ptkpAnnual)), '0');
        $pkp         = Money::floorToThousand($pkpRaw);

        $annualTax = '0';
        foreach ($brackets as $b) {
            $lower = Money::of((string) $b['lower_bound']);
            $upper = $b['upper_bound'] === null ? null : Money::of((string) $b['upper_bound']);

            if (Money::cmp($pkp, $lower) <= 0) {
                continue;
            }

            $taxableInLayer = $upper === null
                ? Money::sub($pkp, $lower)
                : Money::sub(Money::min($pkp, $upper), $lower);

            $annualTax = Money::add($annualTax, Money::pct($taxableInLayer, (string) $b['rate_pct']));
        }

        if (! $hasNpwp && Money::cmp($nonNpwpSurcharge, '0') > 0) {
            $factor    = Money::add('1', $nonNpwpSurcharge);
            $annualTax = Money::mul($annualTax, $factor);
        }

        $annualTaxRounded = Money::round($annualTax, $roundingUnit);
        $decTax           = Money::round(Money::sub($annualTaxRounded, Money::of($ytdPph21Paid)), $roundingUnit);

        return [
            'method'         => 'PROGRESSIVE_DEC',
            'annual_gross'   => Money::toDb($gross),
            'biaya_jabatan'  => Money::round($biayaJab, $roundingUnit),
            'neto_setahun'   => Money::round($neto, $roundingUnit),
            'ptkp_annual'    => Money::toDb(Money::of($ptkpAnnual)),
            'pkp'            => $pkp,
            'annual_tax'     => $annualTaxRounded,
            'ytd_pph21_paid' => Money::toDb(Money::of($ytdPph21Paid)),
            'tax'            => $decTax,
        ];
    }
}
