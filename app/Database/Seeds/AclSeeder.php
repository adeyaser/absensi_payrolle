<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Libraries\Uuid;
use CodeIgniter\Database\Seeder;
use Config\AclMatrix;

/**
 * Seed roles, permissions, dan role_permissions dari Config\AclMatrix (database.md §4).
 * Idempoten: aman dijalankan ulang; matriks di DB disinkronkan persis dengan AclMatrix.
 */
class AclSeeder extends Seeder
{
    public function run(): void
    {
        $roleIds = [];

        foreach (AclMatrix::ROLES as $code => $name) {
            $existing = $this->db->table('roles')->where('code', $code)->get()->getRowArray();

            if ($existing === null) {
                $id = Uuid::v4();
                $this->db->table('roles')->insert(['id' => $id, 'code' => $code, 'name' => $name, 'is_system' => 1]);
            } else {
                $id = $existing['id'];
                $this->db->table('roles')->where('id', $id)->update(['name' => $name, 'is_system' => 1]);
            }

            $roleIds[$code] = $id;
        }

        $this->db->transStart();

        foreach (AclMatrix::permissions() as $code => $grants) {
            [$menu, $action] = explode(':', $code, 2);

            $perm = $this->db->table('permissions')->where('code', $code)->get()->getRowArray();

            if ($perm === null) {
                $permId = Uuid::v4();
                $this->db->table('permissions')->insert(['id' => $permId, 'code' => $code, 'menu' => $menu, 'action' => $action]);
            } else {
                $permId = $perm['id'];
            }

            $this->db->table('role_permissions')->where('permission_id', $permId)->delete();

            foreach ($grants as $roleCode => $scope) {
                $this->db->table('role_permissions')->insert([
                    'role_id'       => $roleIds[$roleCode],
                    'permission_id' => $permId,
                    'scope'         => $scope,
                ]);
            }
        }

        // Permission yang sudah tidak ada di matriks dihapus agar tidak ada hak akses yatim.
        $codes = array_keys(AclMatrix::permissions());
        $this->db->table('permissions')->whereNotIn('code', $codes)->delete();

        $this->db->transComplete();
    }
}
