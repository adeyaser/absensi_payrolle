<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Clock;
use App\Services\NotificationService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Pengingat pengajuan yang menunggu persetujuan > 24 jam (in-app + email fallback).
 * Jalankan terjadwal via Task Scheduler / cron: `php spark approval:remind`
 */
class ApprovalRemind extends BaseCommand
{
    protected $group       = 'Absensi';
    protected $name        = 'approval:remind';
    protected $description = 'Kirim pengingat untuk pengajuan PENDING lebih dari 24 jam.';

    public function run(array $params): void
    {
        $db     = db_connect();
        $cutoff = Clock::toDb(Clock::now()->modify('-24 hours'));

        $rows = $db->table('requests r')
            ->select('r.id, r.request_no, r.kind, r.updated_at, s.approver_id, e.full_name AS submitter_name, ea.email AS approver_email')
            ->join('approval_steps s', 's.request_id = r.id AND s.step_no = r.current_step')
            ->join('employees e', 'e.id = r.employee_id')
            ->join('employees ea', 'ea.id = s.approver_id', 'left')
            ->where('r.status', 'PENDING')
            ->where('s.decision', 'WAITING')
            ->where('r.updated_at <=', $cutoff)
            ->get()->getResultArray();

        $notif = new NotificationService($db);
        $sent  = 0;

        foreach ($rows as $row) {
            if (empty($row['approver_id'])) {
                continue;
            }

            $title = "Pengingat: Pengajuan {$row['request_no']} menunggu > 24 jam";
            $body  = "Pengajuan dari {$row['submitter_name']} belum diputuskan.";
            $notif->notifyEmployee($row['approver_id'], $title, $body, 'requests/' . $row['id']);

            // Fallback email bila konfigurasi email SMTP tersedia di .env
            $emailCfg = config('Email');
            if (! empty($row['approver_email']) && ! empty($emailCfg->SMTPHost)) {
                try {
                    $email = service('email');
                    $email->setTo($row['approver_email']);
                    $email->setSubject($title);
                    $email->setMessage($body);
                    $email->send();
                } catch (\Throwable) {
                    // Jangan hentikan loop jika SMTP gagal; notifikasi in-app sudah tercatat.
                }
            }

            $sent++;
        }

        CLI::write("Pengingat dikirim: {$sent} pengajuan.", 'green');
    }
}
