<?php

declare(strict_types=1);

namespace App\Libraries\Auth;

use CodeIgniter\Database\BaseConnection;

/**
 * RBAC + scope (agen.md §6.4, database.md §4). Deny by default.
 * Guard UI hanya menyembunyikan menu; keamanan ditegakkan di sini dan di filter/controller.
 */
class Acl
{
    /** @var array<string, list<string>> */
    private array $teamCache = [];

    public function __construct(private readonly BaseConnection $db)
    {
    }

    /**
     * @return array<string, string> code => scope
     */
    public function permissionsForRole(string $roleId): array
    {
        $rows = $this->db->table('role_permissions rp')
            ->select('p.code, rp.scope')
            ->join('permissions p', 'p.id = rp.permission_id')
            ->where('rp.role_id', $roleId)
            ->get()
            ->getResultArray();

        return array_column($rows, 'scope', 'code');
    }

    public function loadUser(string $userId): ?CurrentUser
    {
        $row = $this->db->table('users u')
            ->select('u.id, u.username, u.role_id, u.employee_id, u.is_active, u.must_change_password, r.code AS role_code, r.name AS role_name, e.full_name, e.is_active AS employee_active, e.deleted_at AS employee_deleted_at')
            ->join('roles r', 'r.id = u.role_id')
            ->join('employees e', 'e.id = u.employee_id', 'left')
            ->where('u.id', $userId)
            ->get()
            ->getRowArray();

        if ($row === null || ! (bool) $row['is_active']) {
            return null;
        }

        if ($row['employee_id'] !== null && (! (bool) $row['employee_active'] || $row['employee_deleted_at'] !== null)) {
            return null;
        }

        return new CurrentUser(
            id: $row['id'],
            username: $row['username'],
            roleCode: $row['role_code'],
            roleName: $row['role_name'],
            employeeId: $row['employee_id'],
            displayName: $row['full_name'] ?? $row['username'],
            mustChangePassword: (bool) $row['must_change_password'],
            permissions: $this->permissionsForRole($row['role_id']),
        );
    }

    /**
     * Seluruh bawahan (rekursif) dari seorang atasan — recursive CTE (database.md §4 aturan 2).
     *
     * @return list<string>
     */
    public function teamEmployeeIds(string $managerEmployeeId): array
    {
        if (isset($this->teamCache[$managerEmployeeId])) {
            return $this->teamCache[$managerEmployeeId];
        }

        $rows = $this->db->query(
            'WITH RECURSIVE team AS (
                SELECT id FROM employees WHERE manager_id = ? AND deleted_at IS NULL
                UNION ALL
                SELECT e.id FROM employees e JOIN team t ON e.manager_id = t.id WHERE e.deleted_at IS NULL
             ) SELECT id FROM team',
            [$managerEmployeeId],
        )->getResultArray();

        return $this->teamCache[$managerEmployeeId] = array_values(array_unique(array_column($rows, 'id')));
    }

    /**
     * Karyawan yang boleh dilihat untuk permission tertentu.
     *
     * @return list<string>|null null = semua (scope ALL); [] = tidak ada
     */
    public function visibleEmployeeIds(CurrentUser $user, string $permission): ?array
    {
        $scope = $user->scope($permission);

        if ($scope === null) {
            return [];
        }

        if ($scope === 'ALL') {
            return null;
        }

        if ($user->employeeId === null) {
            return [];
        }

        if ($scope === 'SELF') {
            return [$user->employeeId];
        }

        return array_values(array_unique([$user->employeeId, ...$this->teamEmployeeIds($user->employeeId)]));
    }

    /**
     * Seperti visibleEmployeeIds, tetapi tanpa diri sendiri — dipakai untuk aksi approve
     * (larangan menyetujui data milik sendiri).
     *
     * @return list<string>|null
     */
    public function approvableEmployeeIds(CurrentUser $user, string $permission): ?array
    {
        $scope = $user->scope($permission);

        if ($scope === null) {
            return [];
        }

        if ($scope === 'ALL') {
            return null;
        }

        if ($user->employeeId === null || $scope === 'SELF') {
            return [];
        }

        return $this->teamEmployeeIds($user->employeeId);
    }

    public function canAccessEmployee(CurrentUser $user, string $permission, string $employeeId): bool
    {
        $ids = $this->visibleEmployeeIds($user, $permission);

        return $ids === null || in_array($employeeId, $ids, true);
    }
}
