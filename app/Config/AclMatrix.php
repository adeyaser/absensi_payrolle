<?php

declare(strict_types=1);

namespace Config;

/**
 * Matriks ACL Role × Menu — database.md §4.
 *
 * Satu-satunya sumber untuk seeder `role_permissions` dan tes yang membandingkan
 * isi database dengan ekspektasi. Format: 'menu:action' => [ROLE => SCOPE].
 * Deny by default: role yang tidak tercantum tidak punya akses.
 */
final class AclMatrix
{
    public const ROLES = [
        'OWNER'   => 'Owner',
        'ADMIN'   => 'Admin',
        'MANAGER' => 'Atasan',
        'STAFF'   => 'Staf',
    ];

    /**
     * @return array<string, array<string, string>>
     */
    public static function permissions(): array
    {
        $self4 = ['STAFF' => 'SELF', 'MANAGER' => 'SELF', 'ADMIN' => 'SELF', 'OWNER' => 'SELF'];

        return [
            'dashboard:view' => ['STAFF' => 'SELF', 'MANAGER' => 'TEAM', 'ADMIN' => 'ALL', 'OWNER' => 'ALL'],

            // Absensi (absen sendiri)
            'attendance:create' => $self4,
            'attendance:view'   => $self4,

            // Riwayat absensi
            'attendance_history:view'   => ['STAFF' => 'SELF', 'MANAGER' => 'TEAM', 'ADMIN' => 'ALL', 'OWNER' => 'ALL'],
            'attendance_history:export' => ['ADMIN' => 'ALL', 'OWNER' => 'ALL'],

            // Verifikasi absen (review wajah/lokasi)
            'attendance_review:view'    => ['MANAGER' => 'TEAM', 'ADMIN' => 'ALL', 'OWNER' => 'ALL'],
            'attendance_review:approve' => ['MANAGER' => 'TEAM', 'ADMIN' => 'ALL'],

            // Titik absensi
            'location:view'   => ['MANAGER' => 'ALL', 'ADMIN' => 'ALL', 'OWNER' => 'ALL'],
            'location:create' => ['ADMIN' => 'ALL'],
            'location:update' => ['ADMIN' => 'ALL'],
            'location:delete' => ['ADMIN' => 'ALL'],

            // Master karyawan (Staf/Atasan: tampilan terbatas)
            'employee:view'   => ['STAFF' => 'SELF', 'MANAGER' => 'TEAM', 'ADMIN' => 'ALL', 'OWNER' => 'ALL'],
            'employee:create' => ['ADMIN' => 'ALL', 'OWNER' => 'ALL'],
            'employee:update' => ['ADMIN' => 'ALL', 'OWNER' => 'ALL'],
            'employee:delete' => ['ADMIN' => 'ALL', 'OWNER' => 'ALL'],
            'employee:export' => ['ADMIN' => 'ALL', 'OWNER' => 'ALL'],

            // Enrollment wajah
            'face:create' => ['STAFF' => 'SELF', 'MANAGER' => 'SELF', 'ADMIN' => 'ALL'],
            'face:update' => ['ADMIN' => 'ALL'],
            'face:delete' => ['ADMIN' => 'ALL'],

            // Cuti/Izin/Lembur (ajukan)
            'request:create' => $self4,
            'request:view'   => $self4,
            'request:update' => ['STAFF' => 'SELF'],

            // Approval pengajuan
            'approval:view'    => ['MANAGER' => 'TEAM', 'ADMIN' => 'ALL', 'OWNER' => 'ALL'],
            'approval:approve' => ['MANAGER' => 'TEAM', 'OWNER' => 'ALL'],

            // Jadwal & shift
            'schedule:view'   => ['STAFF' => 'SELF', 'MANAGER' => 'TEAM', 'ADMIN' => 'ALL', 'OWNER' => 'ALL'],
            'schedule:create' => ['ADMIN' => 'ALL'],
            'schedule:update' => ['ADMIN' => 'ALL'],
            'schedule:delete' => ['ADMIN' => 'ALL'],

            // Payroll — komponen & gaji karyawan
            'salary:view'   => ['ADMIN' => 'ALL', 'OWNER' => 'ALL'],
            'salary:create' => ['ADMIN' => 'ALL'],
            'salary:update' => ['ADMIN' => 'ALL'],

            // Payroll — proses & review
            'payroll:view'   => ['ADMIN' => 'ALL', 'OWNER' => 'ALL'],
            'payroll:create' => ['ADMIN' => 'ALL'],
            'payroll:update' => ['ADMIN' => 'ALL'],
            'payroll:export' => ['ADMIN' => 'ALL'],

            // Payroll — finalisasi
            'payroll:finalize' => ['OWNER' => 'ALL'],

            // Slip gaji
            'payslip:view'   => ['STAFF' => 'SELF', 'MANAGER' => 'SELF', 'ADMIN' => 'ALL', 'OWNER' => 'ALL'],
            'payslip:export' => ['ADMIN' => 'ALL', 'OWNER' => 'ALL'],

            // Parameter regulasi
            'regulation:view'    => ['ADMIN' => 'ALL', 'OWNER' => 'ALL'],
            'regulation:update'  => ['ADMIN' => 'ALL'],
            'regulation:approve' => ['OWNER' => 'ALL'],

            // Laporan
            'report:view'   => ['MANAGER' => 'TEAM', 'ADMIN' => 'ALL', 'OWNER' => 'ALL'],
            'report:export' => ['MANAGER' => 'TEAM', 'ADMIN' => 'ALL', 'OWNER' => 'ALL'],

            // Manajemen user & role (Admin tidak boleh mengelola role OWNER — ditegakkan di UserAccountService)
            'user:view'   => ['ADMIN' => 'ALL', 'OWNER' => 'ALL'],
            'user:create' => ['ADMIN' => 'ALL', 'OWNER' => 'ALL'],
            'user:update' => ['ADMIN' => 'ALL', 'OWNER' => 'ALL'],
            'user:delete' => ['OWNER' => 'ALL'],

            'audit:view' => ['ADMIN' => 'ALL', 'OWNER' => 'ALL'],

            'setting:view'   => ['ADMIN' => 'ALL', 'OWNER' => 'ALL'],
            'setting:update' => ['ADMIN' => 'ALL', 'OWNER' => 'ALL'],
        ];
    }
}
