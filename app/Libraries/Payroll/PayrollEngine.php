<?php

declare(strict_types=1);

namespace App\Libraries\Payroll;

use App\Libraries\Money;

/**
 * Fungsi murni penghitung slip gaji (agen.md §6.3, database.md §3).
 *
 * Urutan:
 *   komponen gaji (prorata bila masuk/keluar tengah bulan) → potongan alpa → lembur →
 *   dasar BPJS → BPJS → bruto PPh (termasuk KES/JKK/JKM perusahaan) → PPh 21 (TER / PROGRESSIVE_DEC) → THP.
 */
final class PayrollEngine
{
    /**
     * @param array<string, mixed> $input  Data karyawan, komponen gaji, kehadiran, lembur, YTD
     * @param array<string, mixed> $params Parameter regulasi yang dimuat dari DB berdasarkan effective_from
     *
     * @return array<string, mixed>
     */
    public static function calculatePayslip(array $input, array $params): array
    {
        $roundingUnit   = (int) ($params['payroll_rounding_unit'] ?? 1);
        $workDays       = max(1, (int) ($input['work_days'] ?? 22));
        $activeDays     = max(0, min($workDays, (int) ($input['active_work_days'] ?? $workDays)));
        $presentDays    = max(0, (int) ($input['present_days'] ?? $activeDays));
        $absentDays     = max(0, (int) ($input['absent_days'] ?? 0));
        $prorataFactor  = $activeDays < $workDays ? Money::div((string) $activeDays, (string) $workDays) : '1';

        $items          = [];
        $fixedWageFull  = '0';
        $bpjsBase       = '0';
        $totalEarnings  = '0';
        $taxableEarning = '0';
        $otherDeduction = '0';

        foreach ((array) ($input['components'] ?? []) as $comp) {
            $rawAmt = Money::of((string) $comp['amount']);
            $method = strtoupper((string) ($comp['calc_method'] ?? 'FIXED'));
            $type   = strtoupper((string) ($comp['type'] ?? 'EARNING'));
            $isFix  = (bool) ($comp['is_fixed'] ?? true);

            if ($type === 'EARNING' && $isFix) {
                $fixedWageFull = Money::add($fixedWageFull, $rawAmt);
            }
            if ($type === 'EARNING' && (bool) ($comp['is_bpjs_base'] ?? false)) {
                $bpjsBase = Money::add($bpjsBase, $rawAmt);
            }

            if ($method === 'PER_ATTENDANCE_DAY') {
                $amount = Money::round(Money::mul($rawAmt, (string) $presentDays), $roundingUnit);
                $note   = "{$presentDays} hari hadir";
            } else {
                $amount = ($type === 'EARNING' && $isFix && $activeDays < $workDays)
                    ? Money::round(Money::mul($rawAmt, $prorataFactor), $roundingUnit)
                    : Money::round($rawAmt, $roundingUnit);
                $note   = ($type === 'EARNING' && $isFix && $activeDays < $workDays) ? "Prorata {$activeDays}/{$workDays} hari" : null;
            }

            if ($type === 'EARNING') {
                $totalEarnings = Money::add($totalEarnings, $amount);
                if ((bool) ($comp['is_taxable'] ?? true)) {
                    $taxableEarning = Money::add($taxableEarning, $amount);
                }
            } else {
                $otherDeduction = Money::add($otherDeduction, $amount);
            }

            $items[] = [
                'component_code' => $comp['code'] ?? null,
                'label'          => $comp['name'],
                'type'           => $type,
                'amount'         => $amount,
                'note'           => $note,
            ];
        }

        // Potongan alpa (database.md §3: (gaji_pokok + tunj_tetap) / hari_kerja_periode × hari_alpa)
        $absentDeduction = '0.00';
        if ((bool) ($params['absent_deduction_enabled'] ?? true) && $absentDays > 0 && Money::cmp($fixedWageFull, '0') > 0) {
            $perDay          = Money::div($fixedWageFull, (string) $workDays);
            $absentDeduction = Money::round(Money::mul($perDay, (string) $absentDays), $roundingUnit);
            $otherDeduction  = Money::add($otherDeduction, $absentDeduction);
            $taxableEarning  = Money::max(Money::sub($taxableEarning, $absentDeduction), '0');

            $items[] = [
                'component_code' => 'ABSENT_DED',
                'label'          => 'Potongan Alpa / Cuti Tanpa Gaji',
                'type'           => 'DEDUCTION',
                'amount'         => $absentDeduction,
                'note'           => "{$absentDays} hari",
            ];
        }

        // Potongan keterlambatan (opsional sesuai kebijakan perusahaan di payroll_settings)
        $lateCount     = max(0, (int) ($input['late_count'] ?? 0));
        $latePerEvent  = Money::max(Money::of((string) ($params['late_deduction_amount'] ?? '0')), '0');
        if ((bool) ($params['late_deduction_enabled'] ?? false) && $lateCount > 0 && Money::cmp($latePerEvent, '0') > 0) {
            $lateDeduction  = Money::round(Money::mul($latePerEvent, (string) $lateCount), $roundingUnit);
            $otherDeduction = Money::add($otherDeduction, $lateDeduction);
            $taxableEarning = Money::max(Money::sub($taxableEarning, $lateDeduction), '0');

            $items[] = [
                'component_code' => 'LATE_DED',
                'label'          => 'Potongan Terlambat',
                'type'           => 'DEDUCTION',
                'amount'         => $lateDeduction,
                'note'           => "{$lateCount} kali",
            ];
        }

        // Potongan izin (opsional sesuai kebijakan perusahaan di payroll_settings)
        $permitDays = max(0.0, (float) ($input['permit_days'] ?? 0));
        if ((bool) ($params['permit_deduction_enabled'] ?? false) && $permitDays > 0 && Money::cmp($fixedWageFull, '0') > 0) {
            $perDay          = Money::div($fixedWageFull, (string) $workDays);
            $permitDeduction = Money::round(Money::mul($perDay, (string) $permitDays), $roundingUnit);
            $otherDeduction  = Money::add($otherDeduction, $permitDeduction);
            $taxableEarning  = Money::max(Money::sub($taxableEarning, $permitDeduction), '0');

            $items[] = [
                'component_code' => 'PERMIT_DED',
                'label'          => 'Potongan Izin',
                'type'           => 'DEDUCTION',
                'amount'         => $permitDeduction,
                'note'           => number_format($permitDays, 1, ',', '.') . ' hari',
            ];
        }

        // Lembur approved
        $ot = OvertimeCalculator::calculate(
            $fixedWageFull,
            (array) ($input['overtime_records'] ?? []),
            (int) ($params['overtime_divisor'] ?? 173),
            $roundingUnit,
            $params,
        );

        if (Money::cmp($ot['total_amount'], '0') > 0) {
            $totalEarnings  = Money::add($totalEarnings, $ot['total_amount']);
            $taxableEarning = Money::add($taxableEarning, $ot['total_amount']);
            $items[]        = [
                'component_code' => 'OVERTIME',
                'label'          => 'Upah Lembur',
                'type'           => 'EARNING',
                'amount'         => $ot['total_amount'],
                'note'           => $ot['total_hours'] . ' jam',
            ];
        }

        // Tunjangan Hari Raya (THR): kena PPh 21, tidak masuk dasar upah BPJS
        $thrCfg    = (array) ($input['thr'] ?? []);
        $thrMode   = strtoupper((string) ($thrCfg['mode'] ?? 'NONE'));
        $thrAmount = '0.00';
        $thrNote   = null;

        if ($thrMode === 'ONE_MONTH' && Money::cmp($fixedWageFull, '0') > 0) {
            $thrAmount = Money::round($fixedWageFull, $roundingUnit);
            $thrNote   = '1 bulan gaji tetap';
        } elseif ($thrMode === 'ONE_MONTH_PRORATA' && Money::cmp($fixedWageFull, '0') > 0) {
            $months = max(0, (int) ($thrCfg['service_months'] ?? 12));
            if ($months >= 12) {
                $thrAmount = Money::round($fixedWageFull, $roundingUnit);
                $thrNote   = '1 bulan gaji tetap (≥ 12 bln)';
            } elseif ($months > 0) {
                $ratio     = Money::div((string) $months, '12');
                $thrAmount = Money::round(Money::mul($fixedWageFull, $ratio), $roundingUnit);
                $thrNote   = "Prorata masa kerja {$months}/12 bln";
            }
        } elseif ($thrMode === 'MANUAL') {
            $rawThr = Money::max(Money::of((string) ($thrCfg['manual_amount'] ?? '0')), '0');
            if (Money::cmp($rawThr, '0') > 0) {
                $thrAmount = Money::round($rawThr, $roundingUnit);
                $thrNote   = 'Nominal manual';
            }
        }

        if (Money::cmp($thrAmount, '0') > 0) {
            $totalEarnings  = Money::add($totalEarnings, $thrAmount);
            $taxableEarning = Money::add($taxableEarning, $thrAmount);
            $items[]        = [
                'component_code' => 'THR',
                'label'          => 'Tunjangan Hari Raya (THR)',
                'type'           => 'EARNING',
                'amount'         => $thrAmount,
                'note'           => $thrNote,
            ];
        }

        // BPJS
        $bpjs = BpjsCalculator::calculate(
            $bpjsBase,
            (string) ($input['jkk_risk_class'] ?? '0.24'),
            (array) ($params['bpjs_rates'] ?? []),
            $roundingUnit,
        );

        foreach ([
            ['BPJS_KES_EMP', 'BPJS Kesehatan (Karyawan)', 'DEDUCTION', $bpjs['bpjs_kes_employee']],
            ['JHT_EMP', 'BPJS JHT (Karyawan)', 'DEDUCTION', $bpjs['jht_employee']],
            ['JP_EMP', 'BPJS JP (Karyawan)', 'DEDUCTION', $bpjs['jp_employee']],
            ['BPJS_KES_ER', 'BPJS Kesehatan (Perusahaan)', 'EMPLOYER_COST', $bpjs['bpjs_kes_employer']],
            ['JHT_ER', 'BPJS JHT (Perusahaan)', 'EMPLOYER_COST', $bpjs['jht_employer']],
            ['JP_ER', 'BPJS JP (Perusahaan)', 'EMPLOYER_COST', $bpjs['jp_employer']],
            ['JKK_ER', 'BPJS JKK (Perusahaan)', 'EMPLOYER_COST', $bpjs['jkk_employer']],
            ['JKM_ER', 'BPJS JKM (Perusahaan)', 'EMPLOYER_COST', $bpjs['jkm_employer']],
        ] as [$code, $label, $type, $amt]) {
            if (Money::cmp($amt, '0') > 0) {
                $items[] = ['component_code' => $code, 'label' => $label, 'type' => $type, 'amount' => $amt, 'note' => null];
            }
        }

        // Bruto PPh 21 = penghasilan bruto + premi perusahaan (KES + JKK + JKM) — antislop.md §4
        $baseGrossPph = Money::add($taxableEarning, $bpjs['employer_taxable_total']);
        $taxMethod    = strtoupper((string) ($input['tax_method'] ?? ($params['default_tax_method'] ?? 'GROSS')));
        $isTrueUp     = (bool) ($input['is_december_or_resign'] ?? false);

        $ptkpStatus  = (string) ($input['ptkp_status'] ?? 'TK/0');
        $ptkpInfo    = $params['ptkp'][$ptkpStatus] ?? ['annual_amount' => '54000000.00', 'ter_category' => 'A'];
        $terCategory = (string) $ptkpInfo['ter_category'];
        $terTable    = (array) ($params['ter_rates'][$terCategory] ?? []);

        $calcTax = static function (string $gross) use ($isTrueUp, $terTable, $input, $bpjs, $ptkpInfo, $params, $roundingUnit): array {
            if (! $isTrueUp) {
                return Pph21Calculator::calculateTer($gross, $terTable, $roundingUnit);
            }

            $annualGross = Money::add(Money::of((string) ($input['ytd_gross_before'] ?? '0')), $gross);
            $curJhtJp    = Money::add($bpjs['jht_employee'], $bpjs['jp_employee']);
            $annualJhtJp = Money::add(Money::of((string) ($input['ytd_jht_jp_before'] ?? '0')), $curJhtJp);

            return Pph21Calculator::calculateProgressiveTrueUp(
                annualGross: $annualGross,
                annualJhtJpEmployee: $annualJhtJp,
                ptkpAnnual: (string) $ptkpInfo['annual_amount'],
                ytdPph21Paid: (string) ($input['ytd_pph21_before'] ?? '0'),
                hasNpwp: ! empty($input['npwp']),
                brackets: (array) ($params['pph21_brackets'] ?? []),
                biayaJabatanPct: (string) ($params['biaya_jabatan_pct'] ?? '5'),
                biayaJabatanMaxYear: (string) ($params['biaya_jabatan_max_year'] ?? '6000000'),
                nonNpwpSurcharge: (string) ($params['non_npwp_surcharge'] ?? '0.20'),
                roundingUnit: $roundingUnit,
            );
        };

        $taxAllowance = '0.00';
        if ($taxMethod === 'GROSS_UP') {
            // Iterasi konvergen untuk menemukan tunjangan pajak = PPh 21
            $tunj = '0.00';
            $pph  = $calcTax($baseGrossPph);
            for ($i = 0; $i < 15; $i++) {
                $pph = $calcTax(Money::add($baseGrossPph, $tunj));
                $next = Money::max($pph['tax'], '0.00');
                if (Money::cmp($next, $tunj) === 0) {
                    break;
                }
                $tunj = $next;
            }
            $taxAllowance  = $tunj;
            $grossPphFinal = Money::add($baseGrossPph, $taxAllowance);
            $totalEarnings = Money::add($totalEarnings, $taxAllowance);

            if (Money::cmp($taxAllowance, '0') > 0) {
                $items[] = [
                    'component_code' => 'TAX_ALLOWANCE',
                    'label'          => 'Tunjangan Pajak (Gross-Up)',
                    'type'           => 'EARNING',
                    'amount'         => $taxAllowance,
                    'note'           => null,
                ];
            }
        } else {
            $grossPphFinal = $baseGrossPph;
            $pph           = $calcTax($grossPphFinal);
        }

        $pph21Amount = $pph['tax'];
        if (Money::cmp($pph21Amount, '0') !== 0) {
            $items[] = [
                'component_code' => 'PPH21',
                'label'          => $taxMethod === 'NET' ? 'PPh 21 (Ditanggung Perusahaan)' : 'PPh 21',
                'type'           => $taxMethod === 'NET' ? 'EMPLOYER_COST' : 'DEDUCTION',
                'amount'         => $pph21Amount,
                'note'           => $pph['method'] . ($taxMethod !== 'GROSS' ? " · {$taxMethod}" : ''),
            ];
        }

        // Total potongan karyawan & THP
        $pph21Deducted   = $taxMethod === 'NET' ? '0.00' : $pph21Amount;
        $totalDeductions = Money::toDb(Money::add(Money::add($bpjs['employee_total'], $otherDeduction), $pph21Deducted));
        $netPay          = Money::toDb(Money::sub($totalEarnings, $totalDeductions));

        $snapshot = [
            'engine_version'        => '1.0',
            'tax_method'            => $taxMethod,
            'ptkp_status'           => $ptkpStatus,
            'ter_category'          => $terCategory,
            'has_npwp'              => ! empty($input['npwp']),
            'work_days'             => $workDays,
            'active_work_days'      => $activeDays,
            'present_days'          => $presentDays,
            'absent_days'           => $absentDays,
            'fixed_wage_full'       => Money::toDb($fixedWageFull),
            'overtime'              => $ot,
            'bpjs'                  => $bpjs,
            'gross_pph'             => Money::toDb($grossPphFinal),
            'tax_allowance'         => $taxAllowance,
            'pph21_detail'          => $pph,
            'payroll_rounding_unit' => $roundingUnit,
        ];

        return [
            'work_days'         => $workDays,
            'present_days'      => $presentDays,
            'absent_days'       => $absentDays,
            'late_count'        => (int) ($input['late_count'] ?? 0),
            'leave_days'        => (float) ($input['leave_days'] ?? 0),
            'gross_income'      => Money::toDb($grossPphFinal),
            'total_earnings'    => Money::toDb($totalEarnings),
            'total_deductions'  => $totalDeductions,
            'bpjs_kes_employee' => $bpjs['bpjs_kes_employee'],
            'bpjs_kes_employer' => $bpjs['bpjs_kes_employer'],
            'jht_employee'      => $bpjs['jht_employee'],
            'jht_employer'      => $bpjs['jht_employer'],
            'jp_employee'       => $bpjs['jp_employee'],
            'jp_employer'       => $bpjs['jp_employer'],
            'jkk_employer'      => $bpjs['jkk_employer'],
            'jkm_employer'      => $bpjs['jkm_employer'],
            'pph21'             => $pph21Amount,
            'pph21_method'      => $pph['method'],
            'net_pay'           => $netPay,
            'calc_snapshot'     => $snapshot,
            'items'             => $items,
        ];
    }
}
