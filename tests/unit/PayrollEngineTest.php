<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\Payroll\OvertimeCalculator;
use App\Libraries\Payroll\PayrollEngine;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Golden tests perhitungan payroll (agen.md §6.3, antislop.md §7):
 * - TER kategori A, B, C
 * - Gaji di atas cap BPJS KES (12 jt) & JP (10.547.400)
 * - Desember true-up progresif + tanpa NPWP (+20%)
 * - Prorata masuk tengah periode
 * - Lembur hari kerja & hari libur (pembagi 173)
 * - Skema NET & GROSS_UP
 */
final class PayrollEngineTest extends CIUnitTestCase
{
    /** @return array<string, mixed> */
    private function sampleParams(): array
    {
        return [
            'bpjs_rates' => [
                'KES' => ['employer_pct' => '4.000', 'employee_pct' => '1.000', 'wage_cap' => '12000000.00'],
                'JHT' => ['employer_pct' => '3.700', 'employee_pct' => '2.000', 'wage_cap' => null],
                'JP'  => ['employer_pct' => '2.000', 'employee_pct' => '1.000', 'wage_cap' => '10547400.00'],
                'JKK' => ['employer_pct' => '0.240', 'employee_pct' => '0.000', 'wage_cap' => null],
                'JKM' => ['employer_pct' => '0.300', 'employee_pct' => '0.000', 'wage_cap' => null],
            ],
            'ptkp' => [
                'TK/0' => ['annual_amount' => '54000000.00', 'ter_category' => 'A'],
                'K/1'  => ['annual_amount' => '63000000.00', 'ter_category' => 'B'],
                'K/3'  => ['annual_amount' => '72000000.00', 'ter_category' => 'C'],
            ],
            'ter_rates' => [
                'A' => [
                    ['gross_from' => '0.00', 'gross_to' => '5400000.00', 'rate_pct' => '0.000'],
                    ['gross_from' => '7500001.00', 'gross_to' => '8550000.00', 'rate_pct' => '1.500'],
                    ['gross_from' => '19750001.00', 'gross_to' => '24150000.00', 'rate_pct' => '9.000'],
                ],
                'B' => [
                    ['gross_from' => '7300001.00', 'gross_to' => '9200000.00', 'rate_pct' => '1.000'],
                ],
                'C' => [
                    ['gross_from' => '7800001.00', 'gross_to' => '8850000.00', 'rate_pct' => '1.000'],
                ],
            ],
            'pph21_brackets' => [
                ['lower_bound' => '0.00', 'upper_bound' => '60000000.00', 'rate_pct' => '5.00'],
                ['lower_bound' => '60000000.00', 'upper_bound' => '250000000.00', 'rate_pct' => '15.00'],
            ],
            'overtime_divisor'         => 173,
            'non_npwp_surcharge'       => '0.20',
            'biaya_jabatan_pct'        => '5',
            'biaya_jabatan_max_year'   => '6000000',
            'payroll_rounding_unit'    => 1,
            'absent_deduction_enabled' => true,
            'default_tax_method'       => 'GROSS',
        ];
    }

    public function testTerCategoryABCIncludesEmployerBpjsInGross(): void
    {
        $baseInput = [
            'components' => [
                ['code' => 'BASIC', 'name' => 'Gaji Pokok', 'type' => 'EARNING', 'is_fixed' => true, 'is_taxable' => true, 'is_bpjs_base' => true, 'calc_method' => 'FIXED', 'amount' => '8000000.00'],
            ],
            'jkk_risk_class' => '0.24',
            'npwp'           => '123456789012345',
        ];

        // Bruto PPh = 8.000.000 + KES_er(320.000) + JKK(19.200) + JKM(24.000) = 8.363.200
        // Cat A (TK/0): 1,5% × 8.363.200 = 125.448
        $resA = PayrollEngine::calculatePayslip($baseInput + ['ptkp_status' => 'TK/0'], $this->sampleParams());
        $this->assertSame('8363200.00', $resA['gross_income']);
        $this->assertSame('125448.00', $resA['pph21']);
        $this->assertSame('TER', $resA['pph21_method']);

        // Cat B (K/1): 1,0% × 8.363.200 = 83.632
        $resB = PayrollEngine::calculatePayslip($baseInput + ['ptkp_status' => 'K/1'], $this->sampleParams());
        $this->assertSame('83632.00', $resB['pph21']);

        // Cat C (K/3): 1,0% × 8.363.200 = 83.632
        $resC = PayrollEngine::calculatePayslip($baseInput + ['ptkp_status' => 'K/3'], $this->sampleParams());
        $this->assertSame('83632.00', $resC['pph21']);
    }

    public function testSalaryAboveBpjsKesAndJpCaps(): void
    {
        $res = PayrollEngine::calculatePayslip([
            'components' => [
                ['code' => 'BASIC', 'name' => 'Gaji Pokok', 'type' => 'EARNING', 'is_fixed' => true, 'is_taxable' => true, 'is_bpjs_base' => true, 'calc_method' => 'FIXED', 'amount' => '20000000.00'],
            ],
            'ptkp_status'    => 'TK/0',
            'jkk_risk_class' => '0.24',
            'npwp'           => '123456789012345',
        ], $this->sampleParams());

        // KES cap 12.000.000 → 1% = 120.000, 4% = 480.000
        $this->assertSame('120000.00', $res['bpjs_kes_employee']);
        $this->assertSame('480000.00', $res['bpjs_kes_employer']);
        // JP cap 10.547.400 → 1% = 105.474, 2% = 210.948
        $this->assertSame('105474.00', $res['jp_employee']);
        $this->assertSame('210948.00', $res['jp_employer']);
        // JHT tanpa cap → 2% × 20jt = 400.000
        $this->assertSame('400000.00', $res['jht_employee']);
    }

    public function testDecemberProgressiveTrueUpWithAndWithoutNpwp(): void
    {
        $common = [
            'components' => [
                ['code' => 'BASIC', 'name' => 'Gaji Pokok', 'type' => 'EARNING', 'is_fixed' => true, 'is_taxable' => true, 'is_bpjs_base' => true, 'calc_method' => 'FIXED', 'amount' => '10000000.00'],
            ],
            'ptkp_status'           => 'TK/0',
            'jkk_risk_class'        => '0.24',
            'is_december_or_resign' => true,
            // 11 bulan sebelumnya (bruto bulanan 10.454.000 × 11 = 114.994.000; JHT+JP emp 300.000 × 11 = 3.300.000)
            'ytd_gross_before'      => '114994000.00',
            'ytd_jht_jp_before'     => '3300000.00',
            'ytd_pph21_before'      => '2500000.00',
        ];

        // Bruto Des = 10.000.000 + 400.000 + 24.000 + 30.000 = 10.454.000
        // Bruto setahun = 125.448.000; Biaya jabatan = min(6.272.400, 6.000.000) = 6.000.000
        // JHT+JP setahun = 3.300.000 + 300.000 = 3.600.000
        // Neto = 125.448.000 - 6.000.000 - 3.600.000 = 115.848.000
        // PKP = floor_to_1000(115.848.000 - 54.000.000) = 61.848.000
        // Pajak setahun = 60.000.000 × 5% (3.000.000) + 1.848.000 × 15% (277.200) = 3.277.200
        // PPh Des (dengan NPWP) = 3.277.200 - 2.500.000 = 777.200
        $withNpwp = PayrollEngine::calculatePayslip($common + ['npwp' => '123456789012345'], $this->sampleParams());
        $this->assertSame('PROGRESSIVE_DEC', $withNpwp['pph21_method']);
        $this->assertSame('777200.00', $withNpwp['pph21']);

        // Tanpa NPWP: 3.277.200 × 1,2 = 3.932.640 → PPh Des = 3.932.640 - 2.500.000 = 1.432.640
        $noNpwp = PayrollEngine::calculatePayslip($common + ['npwp' => null], $this->sampleParams());
        $this->assertSame('1432640.00', $noNpwp['pph21']);
    }

    public function testProrataMidMonthJoinAndOvertimeRates(): void
    {
        $prorata = PayrollEngine::calculatePayslip([
            'work_days'        => 22,
            'active_work_days' => 11,
            'present_days'     => 11,
            'components'       => [
                ['code' => 'BASIC', 'name' => 'Gaji Pokok', 'type' => 'EARNING', 'is_fixed' => true, 'is_taxable' => true, 'is_bpjs_base' => true, 'calc_method' => 'FIXED', 'amount' => '10000000.00'],
            ],
            'ptkp_status'      => 'TK/0',
            'npwp'             => '123456789012345',
        ], $this->sampleParams());
        $this->assertSame('5000000.00', $prorata['total_earnings']);

        // Lembur: upah tetap 17.300.000 / 173 = 100.000 / jam
        // WORKDAY 3 jam = (1×1.5 + 2×2) = 5,5 × 100.000 = 550.000
        // HOLIDAY 10 jam = (8×2 + 1×3 + 1×4) = 23 × 100.000 = 2.300.000
        $ot = OvertimeCalculator::calculate('17300000.00', [
            ['hours' => '3', 'day_type' => 'WORKDAY'],
            ['hours' => '10', 'day_type' => 'HOLIDAY'],
        ], 173, 1);

        $this->assertSame('100000.00', $ot['hourly_rate']);
        $this->assertSame('2850000.00', $ot['total_amount']);

        // Mode FLAT_HOURLY: 3 jam hari kerja × 25.000 + 2 jam libur × 40.000 = 155.000
        $flatOt = OvertimeCalculator::calculate('17300000.00', [
            ['hours' => '3', 'day_type' => 'WORKDAY'],
            ['hours' => '2', 'day_type' => 'HOLIDAY'],
        ], 173, 1, [
            'overtime_mode'              => 'FLAT_HOURLY',
            'overtime_flat_rate_workday' => '25000',
            'overtime_flat_rate_holiday' => '40000',
        ]);
        $this->assertSame('155000.00', $flatOt['total_amount']);

        // Mode FLAT_PER_DAY: 1 hari kerja = 80.000 + 1 hari libur = 100.000 → 180.000 (tidak dikali jam)
        $perDayOt = OvertimeCalculator::calculate('17300000.00', [
            ['hours' => '3', 'day_type' => 'WORKDAY'],
            ['hours' => '5', 'day_type' => 'HOLIDAY'],
        ], 173, 1, [
            'overtime_mode'              => 'FLAT_PER_DAY',
            'overtime_flat_rate_workday' => '80000',
            'overtime_flat_rate_holiday' => '100000',
        ]);
        $this->assertSame('180000.00', $perDayOt['total_amount']);
    }

    public function testNetAndGrossUpTaxMethods(): void
    {
        $base = [
            'components' => [
                ['code' => 'BASIC', 'name' => 'Gaji Pokok', 'type' => 'EARNING', 'is_fixed' => true, 'is_taxable' => true, 'is_bpjs_base' => true, 'calc_method' => 'FIXED', 'amount' => '8000000.00'],
            ],
            'ptkp_status'    => 'TK/0',
            'jkk_risk_class' => '0.24',
            'npwp'           => '123456789012345',
        ];

        $gross = PayrollEngine::calculatePayslip($base + ['tax_method' => 'GROSS'], $this->sampleParams());
        $net   = PayrollEngine::calculatePayslip($base + ['tax_method' => 'NET'], $this->sampleParams());
        $up    = PayrollEngine::calculatePayslip($base + ['tax_method' => 'GROSS_UP'], $this->sampleParams());

        // NET: PPh 21 tetap sama tetapi tidak memotong THP (THP lebih tinggi sebesar PPh 21)
        $this->assertSame($gross['pph21'], $net['pph21']);
        $this->assertSame(bcadd($gross['net_pay'], $gross['pph21'], 2), $net['net_pay']);

        // GROSS_UP: tunjangan pajak = PPh 21, sehingga THP = NET THP
        $this->assertSame($net['net_pay'], $up['net_pay']);
        $this->assertSame($up['pph21'], $up['calc_snapshot']['tax_allowance']);
    }

    public function testThrOneMonthProrataAndManual(): void
    {
        $base = [
            'components' => [
                ['code' => 'BASIC', 'name' => 'Gaji Pokok', 'type' => 'EARNING', 'is_fixed' => true, 'is_taxable' => true, 'is_bpjs_base' => true, 'calc_method' => 'FIXED', 'amount' => '8000000.00'],
                ['code' => 'FIXED_ALLOW', 'name' => 'Tunjangan Tetap', 'type' => 'EARNING', 'is_fixed' => true, 'is_taxable' => true, 'is_bpjs_base' => true, 'calc_method' => 'FIXED', 'amount' => '2000000.00'],
            ],
            'ptkp_status'    => 'TK/0',
            'jkk_risk_class' => '0.24',
            'npwp'           => '123456789012345',
        ];

        // 1 Bulan Gaji Tetap = 10.000.000 → Total Earnings = 20.000.000; BPJS tetap dari 10.000.000 (KES emp = 100.000)
        $oneMonth = PayrollEngine::calculatePayslip($base + ['thr' => ['mode' => 'ONE_MONTH']], $this->sampleParams());
        $this->assertSame('20000000.00', $oneMonth['total_earnings']);
        $this->assertSame('100000.00', $oneMonth['bpjs_kes_employee']);

        // Prorata 6/12 bulan = 5.000.000 → Total Earnings = 15.000.000
        $prorata = PayrollEngine::calculatePayslip($base + ['thr' => ['mode' => 'ONE_MONTH_PRORATA', 'service_months' => 6]], $this->sampleParams());
        $this->assertSame('15000000.00', $prorata['total_earnings']);

        // Manual Admin = 3.500.000 → Total Earnings = 13.500.000
        $manual = PayrollEngine::calculatePayslip($base + ['thr' => ['mode' => 'MANUAL', 'manual_amount' => '3500000']], $this->sampleParams());
        $this->assertSame('13500000.00', $manual['total_earnings']);
    }

    public function testLateAndPermitDeductionToggles(): void
    {
        $input = [
            'work_days'   => 20,
            'late_count'  => 2,
            'permit_days' => 1.0,
            'components'  => [
                ['code' => 'BASIC', 'name' => 'Gaji Pokok', 'type' => 'EARNING', 'is_fixed' => true, 'is_taxable' => true, 'is_bpjs_base' => true, 'calc_method' => 'FIXED', 'amount' => '6000000.00'],
            ],
            'ptkp_status' => 'TK/0',
            'npwp'        => '123456789012345',
        ];

        // Default OFF: tidak ada item LATE_DED maupun PERMIT_DED
        $off   = PayrollEngine::calculatePayslip($input, $this->sampleParams());
        $codes = array_column($off['items'], 'component_code');
        $this->assertNotContains('LATE_DED', $codes);
        $this->assertNotContains('PERMIT_DED', $codes);

        // ON: 2× telat × 25.000 = 50.000; 1 hari izin = 6.000.000 / 20 = 300.000
        $paramsOn = $this->sampleParams() + [
            'late_deduction_enabled'   => true,
            'late_deduction_amount'    => '25000',
            'permit_deduction_enabled' => true,
        ];
        $on    = PayrollEngine::calculatePayslip($input, $paramsOn);
        $byCode = array_column($on['items'], 'amount', 'component_code');
        $this->assertSame('50000.00', $byCode['LATE_DED']);
        $this->assertSame('300000.00', $byCode['PERMIT_DED']);
    }
}
