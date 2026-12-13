<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Libraries\Uuid;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\Seeder;

/**
 * Data contoh untuk PENGEMBANGAN saja: 1 departemen, 4 akun (Owner/Admin/Atasan/Staf), 1 Titik Absensi.
 * Ditolak di environment production.
 *
 *   php spark db:seed DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'Absensi#2026';

    public function run(): void
    {
        if (ENVIRONMENT === 'production') {
            throw new \RuntimeException('DemoSeeder tidak boleh dijalankan di production.');
        }

        $this->call(AclSeeder::class);
        $this->call(SettingSeeder::class);
        $this->call(PayrollRegulationSeeder::class);

        if ($this->db->table('users')->where('username', 'admin')->countAllResults() > 0) {
            $this->call(LeaveTypeSeeder::class);
            $this->seedDemoSalaries();

            return;
        }

        $roles = array_column($this->db->table('roles')->get()->getResultArray(), 'id', 'code');

        $deptOps = Uuid::v4();
        $deptFin = Uuid::v4();
        $this->db->table('departments')->insertBatch([
            ['id' => $deptOps, 'code' => 'OPS', 'name' => 'Operasional'],
            ['id' => $deptFin, 'code' => 'FIN', 'name' => 'Keuangan'],
        ]);

        $posLead  = Uuid::v4();
        $posStaff = Uuid::v4();
        $posHr    = Uuid::v4();
        $posDir   = Uuid::v4();
        $this->db->table('positions')->insertBatch([
            ['id' => $posDir, 'name' => 'Direktur', 'level' => 4],
            ['id' => $posHr, 'name' => 'HR & Admin', 'level' => 2],
            ['id' => $posLead, 'name' => 'Supervisor Operasional', 'level' => 3],
            ['id' => $posStaff, 'name' => 'Staf Operasional', 'level' => 1],
        ]);

        $owner   = Uuid::v4();
        $admin   = Uuid::v4();
        $manager = Uuid::v4();
        $staff1  = Uuid::v4();
        $staff2  = Uuid::v4();

        $people = [
            [$owner, 'EMP-0001', 'Hendra Wijaya', null, $posDir, null, 'OWNER', 'owner.demo'],
            [$admin, 'EMP-0002', 'Rina Kartika', $deptFin, $posHr, $owner, 'ADMIN', 'admin'],
            [$manager, 'EMP-0003', 'Budi Santoso', $deptOps, $posLead, $owner, 'MANAGER', 'atasan'],
            [$staff1, 'EMP-0004', 'Siti Rahmawati', $deptOps, $posStaff, $manager, 'STAFF', 'staf'],
            [$staff2, 'EMP-0005', 'Agus Pratama', $deptOps, $posStaff, $manager, 'STAFF', 'staf2'],
        ];

        $hash = password_hash(self::DEMO_PASSWORD, PASSWORD_ARGON2ID);

        foreach ($people as [$id, $no, $name, $dept, $pos, $mgr, $role, $username]) {
            $this->db->table('employees')->insert([
                'id'            => $id,
                'employee_no'   => $no,
                'full_name'     => $name,
                'department_id' => $dept,
                'position_id'   => $pos,
                'manager_id'    => $mgr,
                'join_date'     => '2025-01-06',
            ]);

            $this->db->table('users')->insert([
                'id'                   => Uuid::v4(),
                'employee_id'          => $id,
                'username'             => $username,
                'password_hash'        => $hash,
                'role_id'              => $roles[$role],
                'must_change_password' => 0,
            ]);
        }

        $this->db->table('attendance_locations')->insert([
            'id'          => Uuid::v4(),
            'name'        => 'Kantor Pusat',
            'address'     => 'Jl. Medan Merdeka Barat, Gambir, Jakarta Pusat',
            'latitude'    => -6.175392,
            'longitude'   => 106.827153,
            'radius_m'    => 100,
            'assign_mode' => 'ALL',
        ]);

        $this->call(LeaveTypeSeeder::class);
        $this->seedDemoSalaries();

        if (is_cli()) {
            CLI::write('Akun demo: owner.demo / admin / atasan / staf / staf2 — password: ' . self::DEMO_PASSWORD, 'green');
        }
    }

    private function seedDemoSalaries(): void
    {
        if ($this->db->table('employee_salary')->countAllResults() > 0) {
            return;
        }

        $comps = array_column($this->db->table('salary_components')->get()->getResultArray(), 'id', 'code');
        if (! isset($comps['BASIC'], $comps['FIXED_ALLOW'], $comps['MEAL'])) {
            return;
        }

        $presets = [
            'EMP-0001' => ['BASIC' => '20000000.00', 'FIXED_ALLOW' => '5000000.00', 'MEAL' => '50000.00'],
            'EMP-0002' => ['BASIC' => '9000000.00',  'FIXED_ALLOW' => '1500000.00', 'MEAL' => '35000.00'],
            'EMP-0003' => ['BASIC' => '12000000.00', 'FIXED_ALLOW' => '2500000.00', 'MEAL' => '40000.00'],
            'EMP-0004' => ['BASIC' => '6500000.00',  'FIXED_ALLOW' => '1000000.00', 'MEAL' => '30000.00'],
            'EMP-0005' => ['BASIC' => '5500000.00',  'FIXED_ALLOW' => '500000.00',  'MEAL' => '30000.00'],
        ];

        $emps = $this->db->table('employees')->select('id, employee_no')->whereIn('employee_no', array_keys($presets))->get()->getResultArray();
        foreach ($emps as $e) {
            foreach ($presets[$e['employee_no']] as $code => $amt) {
                $this->db->table('employee_salary')->insert([
                    'id'             => Uuid::v4(),
                    'employee_id'    => $e['id'],
                    'component_id'   => $comps[$code],
                    'amount'         => $amt,
                    'effective_from' => '2026-01-01',
                ]);
            }
        }
    }
}
