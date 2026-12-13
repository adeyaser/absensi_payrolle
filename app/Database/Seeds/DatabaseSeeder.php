<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Seed produksi: ACL, parameter, shift default, akun Owner pertama.
 * Data contoh untuk pengembangan ada di DemoSeeder (jangan dijalankan di produksi).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(AclSeeder::class);
        $this->call(SettingSeeder::class);
        $this->call(LeaveTypeSeeder::class);
        $this->call(PayrollRegulationSeeder::class);
        $this->call(OwnerSeeder::class);
    }
}
