<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Libraries\Uuid;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\Seeder;

/**
 * Akun Owner pertama. Password acak ditampilkan SEKALI di terminal dan wajib diganti saat login pertama.
 */
class OwnerSeeder extends Seeder
{
    public function run(): void
    {
        $role = $this->db->table('roles')->where('code', 'OWNER')->get()->getRowArray();

        if ($role === null) {
            throw new \RuntimeException('Jalankan AclSeeder terlebih dahulu.');
        }

        $hasOwner = $this->db->table('users')->where('role_id', $role['id'])->countAllResults() > 0;

        if ($hasOwner) {
            return;
        }

        $password   = bin2hex(random_bytes(6));
        $employeeId = Uuid::v4();

        $this->db->table('employees')->insert([
            'id'          => $employeeId,
            'employee_no' => 'OWN-001',
            'full_name'   => 'Owner',
            'join_date'   => date('Y-m-d'),
        ]);

        $this->db->table('users')->insert([
            'id'                   => Uuid::v4(),
            'employee_id'          => $employeeId,
            'username'             => 'owner',
            'password_hash'        => password_hash($password, PASSWORD_ARGON2ID),
            'role_id'              => $role['id'],
            'must_change_password' => 1,
        ]);

        if (is_cli()) {
            CLI::write('Akun Owner dibuat — username: owner, password sementara: ' . $password, 'yellow');
            CLI::write('Password wajib diganti saat login pertama.', 'yellow');
        }
    }
}
