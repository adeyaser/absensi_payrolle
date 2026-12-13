<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Libraries\Settings;
use App\Libraries\Uuid;
use CodeIgniter\Database\Seeder;

/**
 * Seed parameter regulasi payroll ber-versi (BPJS, PTKP, TER PMK 168/2023, Pasal 17 UU HPP)
 * serta komponen gaji standar.
 *
 * DISCLAIMER (implementation-plan.md): Seluruh angka regulasi (khususnya batas upah JP & tabel TER)
 * WAJIB diverifikasi kembali dengan peraturan terbaru BPJS/DJP dan konsultan pajak sebelum digunakan resmi.
 */
class PayrollRegulationSeeder extends Seeder
{
    public const EFFECTIVE_FROM = '2024-01-01';

    public function run(): void
    {
        $this->seedBpjs();
        $this->seedPtkp();
        $this->seedBrackets();
        $this->seedTerRates();
        $this->seedSettings();
        $this->seedComponents();
    }

    private function seedBpjs(): void
    {
        if ($this->db->table('bpjs_rates')->countAllResults() > 0) {
            return;
        }

        // Batas upah JP mengikuti penyesuaian tahunan BPJS Ketenagakerjaan (asumsi 2025/2026: Rp10.547.400 — verifikasi ulang sebelum produksi).
        $rows = [
            ['program' => 'KES', 'employer_pct' => '4.000', 'employee_pct' => '1.000', 'wage_cap' => '12000000.00', 'legal_basis' => 'Perpres 64/2020 (BPJS Kesehatan: 4% perusahaan, 1% pekerja, batas upah Rp12.000.000)'],
            ['program' => 'JHT', 'employer_pct' => '3.700', 'employee_pct' => '2.000', 'wage_cap' => null, 'legal_basis' => 'PP 46/2015 (JHT: 3,7% perusahaan, 2% pekerja, tanpa batas upah)'],
            ['program' => 'JP',  'employer_pct' => '2.000', 'employee_pct' => '1.000', 'wage_cap' => '10547400.00', 'legal_basis' => 'PP 45/2015 (JP: 2% perusahaan, 1% pekerja; batas upah diperbarui tahunan oleh BPJS TK)'],
            ['program' => 'JKK', 'employer_pct' => '0.240', 'employee_pct' => '0.000', 'wage_cap' => null, 'legal_basis' => 'PP 44/2015 (JKK: 0,24%–1,74% sesuai kelas risiko karyawan di tabel employees)'],
            ['program' => 'JKM', 'employer_pct' => '0.300', 'employee_pct' => '0.000', 'wage_cap' => null, 'legal_basis' => 'PP 44/2015 (JKM: 0,30% perusahaan)'],
        ];

        foreach ($rows as $r) {
            $this->db->table('bpjs_rates')->insert(['id' => Uuid::v4(), 'effective_from' => self::EFFECTIVE_FROM] + $r);
        }
    }

    private function seedPtkp(): void
    {
        if ($this->db->table('pph21_ptkp')->countAllResults() > 0) {
            return;
        }

        // PMK 101/PMK.010/2016 + Kategori TER PP 58/2023 & PMK 168/2023
        $rows = [
            ['status' => 'TK/0', 'annual_amount' => '54000000.00', 'ter_category' => 'A'],
            ['status' => 'TK/1', 'annual_amount' => '58500000.00', 'ter_category' => 'A'],
            ['status' => 'K/0',  'annual_amount' => '58500000.00', 'ter_category' => 'A'],
            ['status' => 'TK/2', 'annual_amount' => '63000000.00', 'ter_category' => 'B'],
            ['status' => 'TK/3', 'annual_amount' => '67500000.00', 'ter_category' => 'B'],
            ['status' => 'K/1',  'annual_amount' => '63000000.00', 'ter_category' => 'B'],
            ['status' => 'K/2',  'annual_amount' => '67500000.00', 'ter_category' => 'B'],
            ['status' => 'K/3',  'annual_amount' => '72000000.00', 'ter_category' => 'C'],
        ];

        foreach ($rows as $r) {
            $this->db->table('pph21_ptkp')->insert(['effective_from' => self::EFFECTIVE_FROM] + $r);
        }
    }

    private function seedBrackets(): void
    {
        if ($this->db->table('pph21_brackets')->countAllResults() > 0) {
            return;
        }

        // Pasal 17 ayat (1) huruf a UU HPP (UU No. 7 Tahun 2021)
        $rows = [
            ['lower_bound' => '0.00',           'upper_bound' => '60000000.00',   'rate_pct' => '5.00'],
            ['lower_bound' => '60000000.00',    'upper_bound' => '250000000.00',  'rate_pct' => '15.00'],
            ['lower_bound' => '250000000.00',   'upper_bound' => '500000000.00',  'rate_pct' => '25.00'],
            ['lower_bound' => '500000000.00',   'upper_bound' => '5000000000.00', 'rate_pct' => '30.00'],
            ['lower_bound' => '5000000000.00',  'upper_bound' => null,            'rate_pct' => '35.00'],
        ];

        foreach ($rows as $r) {
            $this->db->table('pph21_brackets')->insert(['effective_from' => self::EFFECTIVE_FROM] + $r);
        }
    }

    private function seedTerRates(): void
    {
        if ($this->db->table('pph21_ter_rates')->countAllResults() > 0) {
            return;
        }

        // Lampiran PP 58/2023 & PMK 168/2023 — Tarif Efektif Bulanan (Kategori A, B, C).
        // Format: [upper_bound (null = tak terbatas), rate_pct]. lower_bound otomatis disambung dari lapisan sebelumnya + 1.
        $tables = [
            'A' => [
                [5400000, '0.000'], [5650000, '0.250'], [5950000, '0.500'], [6300000, '0.750'],
                [6750000, '1.000'], [7500000, '1.250'], [8550000, '1.500'], [9650000, '1.750'],
                [10050000, '2.000'], [10350000, '2.250'], [10700000, '2.500'], [11050000, '3.000'],
                [11600000, '3.500'], [12500000, '4.000'], [13750000, '5.000'], [15100000, '6.000'],
                [16950000, '7.000'], [19750000, '8.000'], [24150000, '9.000'], [26450000, '10.000'],
                [28000000, '11.000'], [30050000, '12.000'], [32400000, '13.000'], [35400000, '14.000'],
                [39100000, '15.000'], [43850000, '16.000'], [47800000, '17.000'], [51400000, '18.000'],
                [56300000, '19.000'], [62200000, '20.000'], [68600000, '21.000'], [77500000, '22.000'],
                [89000000, '23.000'], [103000000, '24.000'], [125000000, '25.000'], [157000000, '26.000'],
                [206000000, '27.000'], [337000000, '28.000'], [454000000, '29.000'], [550000000, '30.000'],
                [695000000, '31.000'], [910000000, '32.000'], [1400000000, '33.000'], [null, '34.000'],
            ],
            'B' => [
                [6200000, '0.000'], [6500000, '0.250'], [6850000, '0.500'], [7300000, '0.750'],
                [9200000, '1.000'], [10750000, '1.500'], [11250000, '2.000'], [11600000, '2.500'],
                [12600000, '3.000'], [13600000, '4.000'], [14950000, '5.000'], [16400000, '6.000'],
                [18450000, '7.000'], [21850000, '8.000'], [26000000, '9.000'], [27700000, '10.000'],
                [29350000, '11.000'], [31450000, '12.000'], [33950000, '13.000'], [37100000, '14.000'],
                [41100000, '15.000'], [45800000, '16.000'], [49500000, '17.000'], [53800000, '18.000'],
                [58500000, '19.000'], [64000000, '20.000'], [71000000, '21.000'], [80000000, '22.000'],
                [93000000, '23.000'], [109000000, '24.000'], [129000000, '25.000'], [163000000, '26.000'],
                [211000000, '27.000'], [374000000, '28.000'], [459000000, '29.000'], [555000000, '30.000'],
                [704000000, '31.000'], [957000000, '32.000'], [1405000000, '33.000'], [null, '34.000'],
            ],
            'C' => [
                [6600000, '0.000'], [6950000, '0.250'], [7350000, '0.500'], [7800000, '0.750'],
                [8850000, '1.000'], [9800000, '1.250'], [10950000, '1.500'], [11200000, '1.750'],
                [12050000, '2.000'], [12950000, '3.000'], [14150000, '4.000'], [15550000, '5.000'],
                [17050000, '6.000'], [19500000, '7.000'], [22700000, '8.000'], [26600000, '9.000'],
                [28100000, '10.000'], [30100000, '11.000'], [32600000, '12.000'], [35400000, '13.000'],
                [38900000, '14.000'], [43000000, '15.000'], [47400000, '16.000'], [51200000, '17.000'],
                [55800000, '18.000'], [60400000, '19.000'], [66700000, '20.000'], [74500000, '21.000'],
                [83200000, '22.000'], [95600000, '23.000'], [110000000, '24.000'], [134000000, '25.000'],
                [169000000, '26.000'], [221000000, '27.000'], [390000000, '28.000'], [463000000, '29.000'],
                [561000000, '30.000'], [709000000, '31.000'], [965000000, '32.000'], [1419000000, '33.000'],
                [null, '34.000'],
            ],
        ];

        $batch = [];
        foreach ($tables as $cat => $layers) {
            $prevUpper = 0;
            foreach ($layers as $idx => [$upper, $rate]) {
                $from      = $idx === 0 ? 0 : $prevUpper + 1;
                $batch[]   = [
                    'category'       => $cat,
                    'gross_from'     => number_format($from, 2, '.', ''),
                    'gross_to'       => $upper === null ? null : number_format($upper, 2, '.', ''),
                    'rate_pct'       => $rate,
                    'effective_from' => self::EFFECTIVE_FROM,
                ];
                $prevUpper = $upper ?? $prevUpper;
            }
        }

        $this->db->table('pph21_ter_rates')->insertBatch($batch);
    }

    private function seedSettings(): void
    {
        $settings = new Settings($this->db);
        $defaults = [
            'overtime_divisor'         => 173,
            'non_npwp_surcharge'       => 0.20,
            'biaya_jabatan_pct'        => 5,
            'biaya_jabatan_max_year'   => 6000000,
            'payroll_rounding_unit'    => 1,
            'absent_deduction_enabled'  => true,
            'default_tax_method'        => 'GROSS',
            'fixed_work_days_per_month' => 0,
            'umk_warning_floor'         => 0,
        ];

        foreach ($defaults as $key => $val) {
            if ($this->db->table('payroll_settings')->where('key', $key)->countAllResults() === 0) {
                $settings->put($key, $val, self::EFFECTIVE_FROM);
            }
        }
    }

    private function seedComponents(): void
    {
        $components = [
            ['code' => 'BASIC',       'name' => 'Gaji Pokok',          'type' => 'EARNING',   'is_fixed' => 1, 'is_taxable' => 1, 'is_bpjs_base' => 1, 'calc_method' => 'FIXED'],
            ['code' => 'FIXED_ALLOW', 'name' => 'Tunjangan Tetap',     'type' => 'EARNING',   'is_fixed' => 1, 'is_taxable' => 1, 'is_bpjs_base' => 1, 'calc_method' => 'FIXED'],
            ['code' => 'MEAL',        'name' => 'Tunjangan Makan',     'type' => 'EARNING',   'is_fixed' => 0, 'is_taxable' => 1, 'is_bpjs_base' => 0, 'calc_method' => 'PER_ATTENDANCE_DAY'],
            ['code' => 'TRANSPORT',   'name' => 'Tunjangan Transport', 'type' => 'EARNING',   'is_fixed' => 0, 'is_taxable' => 1, 'is_bpjs_base' => 0, 'calc_method' => 'PER_ATTENDANCE_DAY'],
            ['code' => 'BONUS',       'name' => 'Bonus / THR',         'type' => 'EARNING',   'is_fixed' => 0, 'is_taxable' => 1, 'is_bpjs_base' => 0, 'calc_method' => 'FIXED'],
            ['code' => 'OTHER_DED',   'name' => 'Potongan Lain',       'type' => 'DEDUCTION', 'is_fixed' => 1, 'is_taxable' => 0, 'is_bpjs_base' => 0, 'calc_method' => 'FIXED'],
        ];

        foreach ($components as $c) {
            if ($this->db->table('salary_components')->where('code', $c['code'])->countAllResults() === 0) {
                $this->db->table('salary_components')->insert(['id' => Uuid::v4()] + $c);
            }
        }
    }
}
