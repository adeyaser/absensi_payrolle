<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Libraries\Uuid;
use CodeIgniter\Database\Seeder;

/**
 * Seed jenis cuti/izin (implementation-plan.md Fase 3, database.md §2.5) + saldo awal tahun berjalan.
 * Idempoten: aman dijalankan berulang.
 */
class LeaveTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['code' => 'ANNUAL', 'name' => 'Cuti Tahunan', 'default_quota_days' => 12.0, 'is_paid' => 1, 'requires_attachment' => 0, 'deducts_balance' => 1, 'min_service_months' => 12],
            ['code' => 'SICK', 'name' => 'Sakit', 'default_quota_days' => null, 'is_paid' => 1, 'requires_attachment' => 1, 'deducts_balance' => 0, 'min_service_months' => 0],
            ['code' => 'MATERNITY', 'name' => 'Cuti Melahirkan', 'default_quota_days' => 90.0, 'is_paid' => 1, 'requires_attachment' => 1, 'deducts_balance' => 0, 'min_service_months' => 0],
            ['code' => 'MARRIAGE', 'name' => 'Cuti Menikah', 'default_quota_days' => 3.0, 'is_paid' => 1, 'requires_attachment' => 0, 'deducts_balance' => 0, 'min_service_months' => 0],
            ['code' => 'BEREAVEMENT', 'name' => 'Cuti Duka', 'default_quota_days' => 2.0, 'is_paid' => 1, 'requires_attachment' => 0, 'deducts_balance' => 0, 'min_service_months' => 0],
            ['code' => 'PERMIT', 'name' => 'Izin Khusus', 'default_quota_days' => null, 'is_paid' => 1, 'requires_attachment' => 0, 'deducts_balance' => 0, 'min_service_months' => 0],
            ['code' => 'UNPAID', 'name' => 'Izin Tanpa Gaji', 'default_quota_days' => null, 'is_paid' => 0, 'requires_attachment' => 0, 'deducts_balance' => 0, 'min_service_months' => 0],
            ['code' => 'OFFICIAL_TRIP', 'name' => 'Dinas Luar', 'default_quota_days' => null, 'is_paid' => 1, 'requires_attachment' => 0, 'deducts_balance' => 0, 'min_service_months' => 0],
        ];

        foreach ($types as $t) {
            $exists = $this->db->table('leave_types')->where('code', $t['code'])->countAllResults() > 0;
            if (! $exists) {
                $this->db->table('leave_types')->insert(['id' => Uuid::v4()] + $t);
            }
        }

        // Inisialisasi saldo Cuti Tahunan (12 hari) untuk karyawan aktif yang belum punya saldo tahun ini.
        $annual = $this->db->table('leave_types')->where('code', 'ANNUAL')->get()->getRowArray();
        if ($annual !== null) {
            $year = (int) date('Y');
            $emps = $this->db->table('employees')
                ->select('id')
                ->where('deleted_at IS NULL', null, false)
                ->where('is_active', 1)
                ->get()->getResultArray();

            foreach ($emps as $emp) {
                $has = $this->db->table('leave_balances')
                    ->where('employee_id', $emp['id'])
                    ->where('leave_type_id', $annual['id'])
                    ->where('year', $year)
                    ->countAllResults() > 0;

                if (! $has) {
                    $this->db->table('leave_balances')->insert([
                        'id'            => Uuid::v4(),
                        'employee_id'   => $emp['id'],
                        'leave_type_id' => $annual['id'],
                        'year'          => $year,
                        'quota'         => 12.0,
                        'used'          => 0.0,
                        'carried'       => 0.0,
                    ]);
                }
            }
        }

        // Contoh hari libur nasional (dapat ditambah/diubah oleh Admin)
        $holidays = [
            ['holiday_date' => '2026-01-01', 'name' => 'Tahun Baru Masehi', 'is_joint_leave' => 0],
            ['holiday_date' => '2026-08-17', 'name' => 'Hari Kemerdekaan RI', 'is_joint_leave' => 0],
            ['holiday_date' => '2026-12-25', 'name' => 'Hari Raya Natal', 'is_joint_leave' => 0],
        ];

        foreach ($holidays as $h) {
            $exists = $this->db->table('holidays')->where('holiday_date', $h['holiday_date'])->countAllResults() > 0;
            if (! $exists) {
                $this->db->table('holidays')->insert($h);
            }
        }
    }
}
