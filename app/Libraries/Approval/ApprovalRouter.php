<?php

declare(strict_types=1);

namespace App\Libraries\Approval;

/**
 * Penentuan jalur persetujuan bertingkat — agen.md §6.2 & database.md §2.5.
 * Fungsi murni agar mudah diuji unit.
 */
final class ApprovalRouter
{
    /**
     * Petakan role aplikasi ke submitter_role tabel requests ('STAFF'|'MANAGER'|'OWNER').
     * Admin yang mengajukan cuti/izin mengikuti jalur staf (atasan → owner).
     */
    public static function normalizeSubmitterRole(string $roleCode): string
    {
        return match (strtoupper($roleCode)) {
            'OWNER'   => 'OWNER',
            'MANAGER' => 'MANAGER',
            default   => 'STAFF',
        };
    }

    /**
     * Kembalikan urutan peran penyetuju:
     * - OWNER   → [] (auto-approve)
     * - MANAGER → ['OWNER']
     * - STAFF   → ['MANAGER', 'OWNER'] jika atasan aktif, atau ['OWNER'] jika atasan tidak ada/nonaktif.
     *
     * @return list<'MANAGER'|'OWNER'>
     */
    public static function buildRoute(string $submitterRole, bool $managerActive): array
    {
        $role = self::normalizeSubmitterRole($submitterRole);

        if ($role === 'OWNER') {
            return [];
        }

        if ($role === 'MANAGER') {
            return ['OWNER'];
        }

        return $managerActive ? ['MANAGER', 'OWNER'] : ['OWNER'];
    }
}
