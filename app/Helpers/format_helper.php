<?php

declare(strict_types=1);

if (! function_exists('fmt_dt')) {
    /**
     * Format DATETIME UTC dari DB ke zona waktu tampilan (default WIB).
     */
    function fmt_dt(?string $utcDatetime, string $format = 'd M Y H:i', ?string $tz = null): string
    {
        if ($utcDatetime === null || $utcDatetime === '') {
            return '-';
        }

        $timezone = $tz ?? config('App')->displayTimezone;
        $dt       = new DateTimeImmutable($utcDatetime, new DateTimeZone('UTC'));

        return $dt->setTimezone(new DateTimeZone($timezone))->format($format);
    }
}

if (! function_exists('fmt_meters')) {
    function fmt_meters(float|int|string|null $meters): string
    {
        if ($meters === null || $meters === '') {
            return '-';
        }

        $val = (float) $meters;
        if ($val >= 1000) {
            return number_format($val / 1000, 2, ',', '.') . ' km';
        }

        return number_format($val, 0, ',', '.') . ' m';
    }
}

if (! function_exists('attendance_status_badge')) {
    /**
     * @return array{label: string, class: string}
     */
    function attendance_status_badge(string $status): array
    {
        return match ($status) {
            'VALID'             => ['label' => 'Sah', 'class' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-950/60 dark:text-emerald-300'],
            'PENDING_REVIEW'    => ['label' => 'Perlu Review', 'class' => 'bg-amber-50 text-amber-800 ring-amber-600/20 dark:bg-amber-950/60 dark:text-amber-300'],
            'REJECTED'          => ['label' => 'Ditolak', 'class' => 'bg-rose-50 text-rose-700 ring-rose-600/20 dark:bg-rose-950/60 dark:text-rose-300'],
            'OFFLINE_SYNCED'    => ['label' => 'Sinkron Offline', 'class' => 'bg-sky-50 text-sky-700 ring-sky-600/20 dark:bg-sky-950/60 dark:text-sky-300'],
            'MANUAL_CORRECTION' => ['label' => 'Koreksi Manual', 'class' => 'bg-slate-100 text-slate-700 ring-slate-600/20 dark:bg-slate-800 dark:text-slate-300'],
            default             => ['label' => $status, 'class' => 'bg-slate-100 text-slate-700 ring-slate-600/20'],
        };
    }
}

if (! function_exists('attendance_type_label')) {
    function attendance_type_label(string $type): string
    {
        return match ($type) {
            'CHECK_IN'    => 'Masuk',
            'CHECK_OUT'   => 'Pulang',
            'BREAK_START' => 'Mulai Istirahat',
            'BREAK_END'   => 'Selesai Istirahat',
            default       => $type,
        };
    }
}

if (! function_exists('attendance_flag_label')) {
    function attendance_flag_label(string $flag): string
    {
        return match ($flag) {
            'CLOCK_SKEW'         => 'Jam perangkat tidak sinkron',
            'IMPOSSIBLE_TRAVEL'  => 'Perpindahan lokasi tidak wajar',
            'UNAPPROVED_DEVICE'  => 'Perangkat belum disetujui',
            'LOW_FACE_SCORE'     => 'Skor wajah di bawah ambang',
            'NO_FACE_TEMPLATE'   => 'Belum enroll wajah',
            'LIVENESS_UNVERIFIED' => 'Liveness belum terverifikasi',
            'OFFLINE_QUEUED'     => 'Dikirim dari antrean offline',
            'LOW_ACCURACY'       => 'Akurasi GPS rendah',
            default              => $flag,
        };
    }
}

if (! function_exists('request_status_badge')) {
    /** @return array{label: string, class: string} */
    function request_status_badge(string $status): array
    {
        return match ($status) {
            'DRAFT'         => ['label' => 'Draft', 'class' => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300'],
            'PENDING'       => ['label' => 'Menunggu', 'class' => 'bg-amber-50 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300'],
            'NEED_REVISION' => ['label' => 'Perlu Revisi', 'class' => 'bg-sky-50 text-sky-700 dark:bg-sky-950/60 dark:text-sky-300'],
            'APPROVED'      => ['label' => 'Disetujui', 'class' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300'],
            'REJECTED'      => ['label' => 'Ditolak', 'class' => 'bg-rose-50 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300'],
            'CANCELLED'     => ['label' => 'Dibatalkan', 'class' => 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400'],
            default         => ['label' => $status, 'class' => 'bg-slate-100 text-slate-700'],
        };
    }
}

if (! function_exists('fmt_idr')) {
    function fmt_idr(string|int|float|null $amount): string
    {
        if ($amount === null || $amount === '') {
            return 'Rp 0';
        }

        $num    = (float) $amount;
        $prefix = $num < 0 ? '-Rp ' : 'Rp ';

        return $prefix . number_format(abs($num), 0, ',', '.');
    }
}

if (! function_exists('payroll_status_badge')) {
    /** @return array{label: string, class: string} */
    function payroll_status_badge(string $status): array
    {
        return match ($status) {
            'DRAFT'          => ['label' => 'Draft', 'class' => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300'],
            'REVIEW'         => ['label' => 'Review Admin', 'class' => 'bg-amber-50 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300'],
            'OWNER_APPROVED' => ['label' => 'Disetujui Owner', 'class' => 'bg-sky-50 text-sky-700 dark:bg-sky-950/60 dark:text-sky-300'],
            'FINAL'          => ['label' => 'Final (Terkunci)', 'class' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300'],
            'PAID'           => ['label' => 'Dibayar', 'class' => 'bg-teal-50 text-teal-800 dark:bg-teal-950/60 dark:text-teal-300'],
            default          => ['label' => $status, 'class' => 'bg-slate-100 text-slate-700'],
        };
    }
}

if (! function_exists('request_kind_label')) {
    function request_kind_label(string $kind): string
    {
        return match ($kind) {
            'LEAVE'                 => 'Cuti',
            'PERMIT'                => 'Izin',
            'SICK'                  => 'Sakit',
            'OVERTIME'              => 'Lembur',
            'ATTENDANCE_CORRECTION' => 'Koreksi Absensi',
            default                 => $kind,
        };
    }
}
