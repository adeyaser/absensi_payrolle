<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\Approval\ApprovalRouter;
use App\Libraries\AuditLogger;
use App\Libraries\Auth\CurrentUser;
use App\Libraries\Clock;
use App\Libraries\Uuid;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

/**
 * State machine pengajuan (cuti, izin, sakit, lembur, koreksi absensi) + approval bertingkat.
 * Semua transisi mengunci baris `requests` dengan SELECT ... FOR UPDATE dalam satu transaksi — database.md §2.5.
 */
class RequestService
{
    public const KINDS = [
        'LEAVE'                 => 'Cuti',
        'PERMIT'                => 'Izin',
        'SICK'                  => 'Sakit',
        'OVERTIME'              => 'Lembur',
        'ATTENDANCE_CORRECTION' => 'Koreksi Absensi',
    ];

    public function __construct(
        private readonly BaseConnection $db,
        private readonly LeaveBalanceService $balances,
        private readonly DelegationService $delegations,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
        private readonly string $displayTimezone,
    ) {
    }

    /**
     * Pratinjau langkah rute persetujuan untuk ditampilkan di form pengajuan.
     *
     * @return list<array{step_no: int, step_role: string, approver_id: ?string, approver_name: string, delegated_from: ?string}>
     */
    public function previewRoute(CurrentUser $actor, ?string $onDate = null): array
    {
        if ($actor->employeeId === null) {
            return [];
        }

        return $this->resolveSteps($actor->employeeId, $actor->roleCode, $onDate ?? Clock::now()->format('Y-m-d'));
    }

    /**
     * Buat pengajuan baru (status PENDING, atau DRAFT jika as_draft=true, atau langsung APPROVED jika OWNER).
     *
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, id?: string, status?: string, error?: string}
     */
    public function create(CurrentUser $actor, array $input, ?string $attachmentPath = null): array
    {
        if ($actor->employeeId === null) {
            return ['ok' => false, 'error' => 'Akun Anda belum terhubung dengan data karyawan.'];
        }

        $validated = $this->validateInput($actor->employeeId, $input, $attachmentPath, null);
        if ($validated['error'] !== null) {
            return ['ok' => false, 'error' => $validated['error']];
        }

        $asDraft       = (bool) ($input['as_draft'] ?? false);
        $submitterRole = ApprovalRouter::normalizeSubmitterRole($actor->roleCode);
        $id            = Uuid::v4();
        $reqNo         = $this->generateRequestNo();
        $now           = Clock::nowDb();

        $row = array_merge($validated['row'], [
            'id'             => $id,
            'request_no'     => $reqNo,
            'employee_id'    => $actor->employeeId,
            'submitter_role' => $submitterRole,
            'status'         => $asDraft ? 'DRAFT' : 'PENDING',
            'current_step'   => 1,
            'created_at'     => $now,
            'updated_at'     => $now,
        ]);

        $steps = $asDraft ? [] : $this->resolveSteps($actor->employeeId, $actor->roleCode, Clock::now()->format('Y-m-d'));

        if (! $asDraft && $submitterRole !== 'OWNER' && $steps === []) {
            return ['ok' => false, 'error' => 'Penyetuju (Owner) belum tersedia di sistem. Hubungi Admin.'];
        }

        $this->db->transStart();
        $this->db->table('requests')->insert($row);

        $finalStatus = $row['status'];

        if (! $asDraft) {
            if ($submitterRole === 'OWNER') {
                // Owner auto-approve + terapkan efek idempoten dalam transaksi yang sama.
                $effectErr = $this->finalizeApprovalLocked($id, $actor->id);
                if ($effectErr !== null) {
                    $this->db->transRollback();

                    return ['ok' => false, 'error' => $effectErr];
                }
                $finalStatus = 'APPROVED';
            } else {
                foreach ($steps as $s) {
                    $this->db->table('approval_steps')->insert([
                        'id'             => Uuid::v4(),
                        'request_id'     => $id,
                        'step_no'        => $s['step_no'],
                        'step_role'      => $s['step_role'],
                        'approver_id'    => $s['approver_id'],
                        'delegated_from' => $s['delegated_from'],
                        'decision'       => 'WAITING',
                    ]);
                }

                if (! empty($steps[0]['approver_id'])) {
                    $this->notifications->notifyEmployee(
                        $steps[0]['approver_id'],
                        "Pengajuan {$reqNo} menunggu persetujuan Anda",
                        "{$actor->displayName} mengajukan " . (self::KINDS[$row['kind']] ?? $row['kind']) . '.',
                        'approvals',
                    );
                }
            }
        }

        $this->audit->log($actor->id, 'request.create', 'requests', $id, null, [
            'request_no' => $reqNo,
            'kind'       => $row['kind'],
            'status'     => $finalStatus,
        ]);
        $this->db->transComplete();

        if (! $this->db->transStatus()) {
            return ['ok' => false, 'error' => 'Gagal menyimpan pengajuan.'];
        }

        return ['ok' => true, 'id' => $id, 'status' => $finalStatus];
    }

    /**
     * Revisi & ajukan ulang dari status DRAFT atau NEED_REVISION.
     *
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, error?: string}
     */
    public function resubmit(CurrentUser $actor, string $requestId, array $input, ?string $newAttachmentPath = null): array
    {
        $this->db->transStart();

        $req = $this->db->query('SELECT * FROM requests WHERE id = ? FOR UPDATE', [$requestId])->getRowArray();
        if ($req === null) {
            $this->db->transRollback();

            return ['ok' => false, 'error' => 'Pengajuan tidak ditemukan.'];
        }

        if ($actor->employeeId === null || $req['employee_id'] !== $actor->employeeId) {
            $this->db->transRollback();

            return ['ok' => false, 'error' => 'Anda hanya dapat mengubah pengajuan milik Anda sendiri.'];
        }

        if (! in_array($req['status'], ['DRAFT', 'NEED_REVISION'], true)) {
            $this->db->transRollback();

            return ['ok' => false, 'error' => 'Hanya pengajuan berstatus Draft atau Perlu Revisi yang dapat diajukan ulang.'];
        }

        $attachment = $newAttachmentPath ?? $req['attachment_url'];
        $validated  = $this->validateInput($actor->employeeId, $input, $attachment, $requestId);
        if ($validated['error'] !== null) {
            $this->db->transRollback();

            return ['ok' => false, 'error' => $validated['error']];
        }

        $steps = $this->resolveSteps($actor->employeeId, $actor->roleCode, Clock::now()->format('Y-m-d'));
        $submitterRole = ApprovalRouter::normalizeSubmitterRole($actor->roleCode);

        $update = array_merge($validated['row'], [
            'status'       => 'PENDING',
            'current_step' => 1,
            'updated_at'   => Clock::nowDb(),
        ]);

        $this->db->table('requests')->where('id', $requestId)->update($update);
        $this->db->table('approval_steps')->where('request_id', $requestId)->delete();

        if ($submitterRole === 'OWNER') {
            $effectErr = $this->finalizeApprovalLocked($requestId, $actor->id);
            if ($effectErr !== null) {
                $this->db->transRollback();

                return ['ok' => false, 'error' => $effectErr];
            }
        } else {
            foreach ($steps as $s) {
                $this->db->table('approval_steps')->insert([
                    'id'             => Uuid::v4(),
                    'request_id'     => $requestId,
                    'step_no'        => $s['step_no'],
                    'step_role'      => $s['step_role'],
                    'approver_id'    => $s['approver_id'],
                    'delegated_from' => $s['delegated_from'],
                    'decision'       => 'WAITING',
                ]);
            }

            if (! empty($steps[0]['approver_id'])) {
                $this->notifications->notifyEmployee(
                    $steps[0]['approver_id'],
                    "Revisi pengajuan {$req['request_no']} siap ditinjau",
                    "{$actor->displayName} telah mengajukan ulang pengajuannya.",
                    'approvals',
                );
            }
        }

        $this->audit->log($actor->id, 'request.resubmit', 'requests', $requestId, ['status' => $req['status']], ['status' => $submitterRole === 'OWNER' ? 'APPROVED' : 'PENDING']);
        $this->db->transComplete();

        return $this->db->transStatus()
            ? ['ok' => true]
            : ['ok' => false, 'error' => 'Gagal mengajukan ulang.'];
    }

    /**
     * Keputusan approver pada langkah aktif: APPROVE | REJECT | REVISION.
     * Menegakkan larangan self-approval dan kunci transaksi FOR UPDATE.
     *
     * @return array{ok: bool, status?: string, error?: string}
     */
    public function decide(CurrentUser $actor, string $requestId, string $decision, ?string $note = null): array
    {
        $decision = strtoupper(trim($decision));
        if (! in_array($decision, ['APPROVE', 'REJECT', 'REVISION'], true)) {
            return ['ok' => false, 'error' => 'Keputusan tidak valid.'];
        }

        if ($actor->employeeId === null) {
            return ['ok' => false, 'error' => 'Akun Anda tidak terhubung dengan data karyawan.'];
        }

        $note = trim((string) ($note ?? ''));
        if (in_array($decision, ['REJECT', 'REVISION'], true) && $note === '') {
            return ['ok' => false, 'error' => 'Catatan wajib diisi saat menolak atau meminta revisi.'];
        }

        $this->db->transStart();

        $req = $this->db->query('SELECT * FROM requests WHERE id = ? FOR UPDATE', [$requestId])->getRowArray();
        if ($req === null) {
            $this->db->transRollback();

            return ['ok' => false, 'error' => 'Pengajuan tidak ditemukan.'];
        }

        if ($req['status'] !== 'PENDING') {
            $this->db->transRollback();

            return ['ok' => false, 'error' => 'Pengajuan tidak dalam status menunggu persetujuan.'];
        }

        // Larangan mutlak self-approval (antislop.md §4, database.md §2.5)
        if ($req['employee_id'] === $actor->employeeId) {
            $this->db->transRollback();

            return ['ok' => false, 'error' => 'Anda tidak boleh menyetujui atau memutus pengajuan Anda sendiri.'];
        }

        $step = $this->db->table('approval_steps')
            ->where('request_id', $requestId)
            ->where('step_no', (int) $req['current_step'])
            ->get()->getRowArray();

        if ($step === null || $step['decision'] !== 'WAITING') {
            $this->db->transRollback();

            return ['ok' => false, 'error' => 'Langkah persetujuan tidak aktif.'];
        }

        // Approver harus sesuai langkah (atau delegasi aktif saat ini bagi approver langkah tersebut)
        $isAssigned = $step['approver_id'] === $actor->employeeId;
        if (! $isAssigned && $step['approver_id'] !== null) {
            $resolved = $this->delegations->resolveApprover($step['approver_id']);
            if ($resolved['approver_id'] === $actor->employeeId && $resolved['delegated_from'] !== null) {
                $isAssigned = true;
                $this->db->table('approval_steps')->where('id', $step['id'])->update([
                    'approver_id'    => $actor->employeeId,
                    'delegated_from' => $step['approver_id'],
                ]);
            }
        }

        if (! $isAssigned) {
            $this->db->transRollback();

            return ['ok' => false, 'error' => 'Pengajuan ini bukan giliran persetujuan Anda.'];
        }

        $now          = Clock::nowDb();
        $stepDecision = match ($decision) {
            'APPROVE'  => 'APPROVED',
            'REJECT'   => 'REJECTED',
            'REVISION' => 'REVISION',
        };

        $this->db->table('approval_steps')->where('id', $step['id'])->update([
            'decision'   => $stepDecision,
            'note'       => $note !== '' ? mb_substr($note, 0, 500) : null,
            'decided_at' => $now,
        ]);

        $newStatus = $req['status'];

        if ($decision === 'REJECT') {
            $newStatus = 'REJECTED';
            $this->db->table('requests')->where('id', $requestId)->update(['status' => $newStatus, 'updated_at' => $now]);
            $this->db->table('approval_steps')
                ->where('request_id', $requestId)
                ->where('step_no >', (int) $req['current_step'])
                ->update(['decision' => 'SKIPPED']);

            $this->notifications->notifyEmployee(
                $req['employee_id'],
                "Pengajuan {$req['request_no']} ditolak",
                "Ditolak oleh {$actor->displayName}: {$note}",
                'requests/' . $requestId,
            );
        } elseif ($decision === 'REVISION') {
            $newStatus = 'NEED_REVISION';
            $this->db->table('requests')->where('id', $requestId)->update(['status' => $newStatus, 'updated_at' => $now]);

            $this->notifications->notifyEmployee(
                $req['employee_id'],
                "Pengajuan {$req['request_no']} perlu revisi",
                "Catatan dari {$actor->displayName}: {$note}",
                'requests/' . $requestId,
            );
        } else {
            // APPROVE: cek apakah ada langkah berikutnya
            $nextStep = $this->db->table('approval_steps')
                ->where('request_id', $requestId)
                ->where('step_no', (int) $req['current_step'] + 1)
                ->get()->getRowArray();

            if ($nextStep !== null) {
                $this->db->table('requests')->where('id', $requestId)->update([
                    'current_step' => (int) $nextStep['step_no'],
                    'updated_at'   => $now,
                ]);
                $newStatus = 'PENDING';

                if (! empty($nextStep['approver_id'])) {
                    $this->notifications->notifyEmployee(
                        $nextStep['approver_id'],
                        "Pengajuan {$req['request_no']} menunggu persetujuan akhir",
                        "Telah disetujui tahap 1 oleh {$actor->displayName}.",
                        'approvals',
                    );
                }
            } else {
                // Langkah akhir disetujui → final APPROVED + jalankan efek samping idempoten!
                $effectErr = $this->finalizeApprovalLocked($requestId, $actor->id);
                if ($effectErr !== null) {
                    $this->db->transRollback();

                    return ['ok' => false, 'error' => $effectErr];
                }
                $newStatus = 'APPROVED';

                $this->notifications->notifyEmployee(
                    $req['employee_id'],
                    "Pengajuan {$req['request_no']} disetujui",
                    "Disetujui oleh {$actor->displayName}.",
                    'requests/' . $requestId,
                );
            }
        }

        $this->audit->log($actor->id, 'request.' . strtolower($decision), 'requests', $requestId, [
            'status'       => $req['status'],
            'current_step' => (int) $req['current_step'],
        ], [
            'status' => $newStatus,
            'note'   => $note,
        ]);

        $this->db->transComplete();

        return $this->db->transStatus()
            ? ['ok' => true, 'status' => $newStatus]
            : ['ok' => false, 'error' => 'Gagal memproses keputusan persetujuan.'];
    }

    /**
     * Pembatalan pengajuan oleh pengaju. Jika sudah APPROVED, saldo cuti & lembur di-restore idempoten.
     *
     * @return array{ok: bool, error?: string}
     */
    public function cancel(CurrentUser $actor, string $requestId): array
    {
        $this->db->transStart();

        $req = $this->db->query('SELECT * FROM requests WHERE id = ? FOR UPDATE', [$requestId])->getRowArray();
        if ($req === null) {
            $this->db->transRollback();

            return ['ok' => false, 'error' => 'Pengajuan tidak ditemukan.'];
        }

        if ($actor->employeeId === null || $req['employee_id'] !== $actor->employeeId) {
            $this->db->transRollback();

            return ['ok' => false, 'error' => 'Anda hanya dapat membatalkan pengajuan Anda sendiri.'];
        }

        if (in_array($req['status'], ['REJECTED', 'CANCELLED'], true)) {
            $this->db->transRollback();

            return ['ok' => false, 'error' => 'Pengajuan ini sudah berstatus final dan tidak dapat dibatalkan.'];
        }

        $wasApproved = $req['status'] === 'APPROVED';
        $payload     = $req['payload'] ? (json_decode((string) $req['payload'], true) ?: []) : [];

        if ($wasApproved && ! empty($payload['effects_applied']) && empty($payload['effects_reverted'])) {
            if (! empty($req['leave_type_id']) && ! empty($req['start_date']) && (float) $req['total_days'] > 0) {
                $lt = $this->db->table('leave_types')->where('id', $req['leave_type_id'])->get()->getRowArray();
                if ($lt !== null && (bool) $lt['deducts_balance']) {
                    $year = (int) substr((string) $req['start_date'], 0, 4);
                    $this->balances->restoreLocked($req['employee_id'], $req['leave_type_id'], $year, (float) $req['total_days']);
                }
            }

            if ($req['kind'] === 'OVERTIME') {
                $this->db->table('overtime_records')->where('request_id', $requestId)->delete();
            }

            $payload['effects_reverted'] = true;
        }

        $now = Clock::nowDb();
        $this->db->table('requests')->where('id', $requestId)->update([
            'status'     => 'CANCELLED',
            'payload'    => json_encode($payload, JSON_THROW_ON_ERROR),
            'updated_at' => $now,
        ]);

        $this->db->table('approval_steps')
            ->where('request_id', $requestId)
            ->where('decision', 'WAITING')
            ->update(['decision' => 'SKIPPED']);

        $this->audit->log($actor->id, 'request.cancel', 'requests', $requestId, ['status' => $req['status']], ['status' => 'CANCELLED']);
        $this->db->transComplete();

        return $this->db->transStatus()
            ? ['ok' => true]
            : ['ok' => false, 'error' => 'Gagal membatalkan pengajuan.'];
    }

    /**
     * Terapkan efek samping secara idempoten saat pengajuan menjadi APPROVED (dipanggil di dalam transaksi).
     */
    private function finalizeApprovalLocked(string $requestId, string $actorUserId): ?string
    {
        $req = $this->db->query('SELECT * FROM requests WHERE id = ? FOR UPDATE', [$requestId])->getRowArray();
        if ($req === null) {
            return 'Pengajuan tidak ditemukan.';
        }

        $payload = $req['payload'] ? (json_decode((string) $req['payload'], true) ?: []) : [];
        if (! empty($payload['effects_applied'])) {
            return null; // Sudah pernah diterapkan (idempoten).
        }

        // 1. Potong saldo cuti (hanya saat APPROVED, bukan saat submit — antislop.md §4)
        if (! empty($req['leave_type_id']) && ! empty($req['start_date']) && (float) $req['total_days'] > 0) {
            $lt = $this->db->table('leave_types')->where('id', $req['leave_type_id'])->get()->getRowArray();
            if ($lt !== null && (bool) $lt['deducts_balance']) {
                $year = (int) substr((string) $req['start_date'], 0, 4);
                $ok   = $this->balances->deductLocked($req['employee_id'], $req['leave_type_id'], $year, (float) $req['total_days']);
                if (! $ok) {
                    return 'Saldo cuti karyawan tidak lagi mencukupi untuk menyetujui pengajuan ini.';
                }
            }
        }

        // 2. Catat lembur ke overtime_records (idempoten via cek request_id)
        if ($req['kind'] === 'OVERTIME' && ! empty($req['start_date']) && ! empty($req['start_time']) && ! empty($req['end_time'])) {
            $exists = $this->db->table('overtime_records')->where('request_id', $requestId)->countAllResults() > 0;
            if (! $exists) {
                $hours = self::calculateHours((string) $req['start_time'], (string) $req['end_time']);
                $this->db->table('overtime_records')->insert([
                    'id'          => Uuid::v4(),
                    'employee_id' => $req['employee_id'],
                    'request_id'  => $requestId,
                    'work_date'   => $req['start_date'],
                    'hours'       => $hours,
                    'day_type'    => $this->balances->overtimeDayType((string) $req['start_date']),
                    'amount'      => null, // Dihitung oleh Payroll Engine di Fase 4
                ]);
            }
        }

        // 3. Koreksi absensi → tandai attendances sebagai MANUAL_CORRECTION
        if ($req['kind'] === 'ATTENDANCE_CORRECTION' && ! empty($req['start_date']) && ! empty($req['start_time'])) {
            $corrType = strtoupper((string) ($payload['correction_type'] ?? 'CHECK_IN'));
            if (in_array($corrType, ['CHECK_IN', 'CHECK_OUT'], true)) {
                $localTz    = new DateTimeZone($this->displayTimezone);
                $capturedAt = (new DateTimeImmutable($req['start_date'] . ' ' . $req['start_time'], $localTz))
                    ->setTimezone(new DateTimeZone('UTC'));
                $capturedDb = Clock::toDb($capturedAt);

                $existing = $this->db->table('attendances')
                    ->where('employee_id', $req['employee_id'])
                    ->where('work_date', $req['start_date'])
                    ->where('type', $corrType)
                    ->whereIn('status', ['VALID', 'OFFLINE_SYNCED', 'MANUAL_CORRECTION', 'PENDING_REVIEW'])
                    ->get()->getRowArray();

                if ($existing !== null) {
                    $this->db->table('attendances')->where('id', $existing['id'])->update([
                        'captured_at' => $capturedDb,
                        'status'      => 'MANUAL_CORRECTION',
                        'reviewed_by' => $actorUserId,
                        'reviewed_at' => Clock::nowDb(),
                        'review_note' => 'Koreksi disetujui (' . $req['request_no'] . ')',
                    ]);
                } else {
                    $this->db->table('attendances')->insert([
                        'id'          => Uuid::v7(),
                        'employee_id' => $req['employee_id'],
                        'work_date'   => $req['start_date'],
                        'type'        => $corrType,
                        'captured_at' => $capturedDb,
                        'status'      => 'MANUAL_CORRECTION',
                        'flags'       => json_encode([], JSON_THROW_ON_ERROR),
                        'reviewed_by' => $actorUserId,
                        'reviewed_at' => Clock::nowDb(),
                        'review_note' => 'Koreksi disetujui (' . $req['request_no'] . ')',
                        'created_at'  => Clock::nowDb(),
                    ]);
                }
            }
        }

        $payload['effects_applied'] = true;
        $this->db->table('requests')->where('id', $requestId)->update([
            'status'     => 'APPROVED',
            'payload'    => json_encode($payload, JSON_THROW_ON_ERROR),
            'updated_at' => Clock::nowDb(),
        ]);

        return null;
    }

    /**
     * @return list<array{step_no: int, step_role: string, approver_id: ?string, approver_name: string, delegated_from: ?string}>
     */
    private function resolveSteps(string $employeeId, string $roleCode, string $onDate): array
    {
        $emp = $this->db->table('employees')->select('manager_id')->where('id', $employeeId)->get()->getRowArray();

        $managerRow = null;
        if (! empty($emp['manager_id']) && $emp['manager_id'] !== $employeeId) {
            $managerRow = $this->db->table('employees')
                ->select('id, full_name')
                ->where('id', $emp['manager_id'])
                ->where('is_active', 1)
                ->where('deleted_at IS NULL', null, false)
                ->get()->getRowArray();
        }

        $ownerRow = $this->db->table('users u')
            ->select('e.id, e.full_name')
            ->join('roles r', 'r.id = u.role_id')
            ->join('employees e', 'e.id = u.employee_id')
            ->where('r.code', 'OWNER')
            ->where('u.is_active', 1)
            ->where('e.is_active', 1)
            ->where('e.deleted_at IS NULL', null, false)
            ->where('e.id !=', $employeeId)
            ->limit(1)
            ->get()->getRowArray();

        // Jika manager langsung adalah Owner, tidak perlu 2 langkah ke orang yang sama.
        $managerActive = $managerRow !== null && ($ownerRow === null || $managerRow['id'] !== $ownerRow['id']);
        $roles         = ApprovalRouter::buildRoute($roleCode, $managerActive);
        $steps         = [];
        $stepNo        = 1;

        foreach ($roles as $stepRole) {
            $orig = $stepRole === 'MANAGER' ? $managerRow : $ownerRow;
            if ($orig === null) {
                continue;
            }

            $resolved = $this->delegations->resolveApprover($orig['id'], $onDate);
            // Cegah delegasi menunjuk kembali ke pengaju sendiri.
            if ($resolved['approver_id'] === $employeeId) {
                $resolved = ['approver_id' => $orig['id'], 'delegated_from' => null];
            }

            $apprRow = $this->db->table('employees')->select('full_name')->where('id', $resolved['approver_id'])->get()->getRowArray();

            $steps[] = [
                'step_no'        => $stepNo++,
                'step_role'      => $stepRole,
                'approver_id'    => $resolved['approver_id'],
                'approver_name'  => $apprRow['full_name'] ?? $orig['full_name'],
                'delegated_from' => $resolved['delegated_from'],
            ];
        }

        return $steps;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{error: ?string, row: array<string, mixed>}
     */
    private function validateInput(string $employeeId, array $input, ?string $attachmentPath, ?string $excludeRequestId): array
    {
        $kind   = strtoupper(trim((string) ($input['kind'] ?? '')));
        $reason = trim((string) ($input['reason'] ?? ''));

        if (! array_key_exists($kind, self::KINDS)) {
            return ['error' => 'Jenis pengajuan tidak valid.', 'row' => []];
        }
        if ($reason === '' || mb_strlen($reason) > 1000) {
            return ['error' => 'Alasan pengajuan wajib diisi (maks. 1.000 karakter).', 'row' => []];
        }

        $startDate = trim((string) ($input['start_date'] ?? ''));
        $endDate   = trim((string) ($input['end_date'] ?? $startDate));
        $startTime = trim((string) ($input['start_time'] ?? '')) ?: null;
        $endTime   = trim((string) ($input['end_time'] ?? '')) ?: null;

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            return ['error' => 'Tanggal mulai tidak valid (format YYYY-MM-DD).', 'row' => []];
        }

        $leaveTypeId = null;
        $totalDays   = null;
        $payload     = [];

        if (in_array($kind, ['LEAVE', 'PERMIT', 'SICK'], true)) {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate) || $endDate < $startDate) {
                return ['error' => 'Tanggal selesai harus sama dengan atau setelah tanggal mulai.', 'row' => []];
            }

            $ltId = trim((string) ($input['leave_type_id'] ?? ''));
            $lt   = $ltId !== ''
                ? $this->db->table('leave_types')->where('id', $ltId)->get()->getRowArray()
                : $this->db->table('leave_types')->where('code', $kind === 'SICK' ? 'SICK' : ($kind === 'PERMIT' ? 'PERMIT' : 'ANNUAL'))->get()->getRowArray();

            if ($lt === null) {
                return ['error' => 'Jenis cuti/izin tidak ditemukan.', 'row' => []];
            }

            if ((bool) $lt['requires_attachment'] && ($attachmentPath === null || $attachmentPath === '')) {
                return ['error' => "Pengajuan {$lt['name']} wajib melampirkan bukti (mis. surat dokter)."];
            }

            $totalDays = $this->balances->countWorkingDays($startDate, $endDate);
            if ($totalDays <= 0) {
                return ['error' => 'Rentang tanggal yang dipilih tidak mencakup hari kerja aktif.', 'row' => []];
            }

            if ($this->balances->hasOverlap($employeeId, $startDate, $endDate, $excludeRequestId)) {
                return ['error' => 'Tanggal pengajuan bentrok dengan pengajuan lain yang masih aktif atau sudah disetujui.', 'row' => []];
            }

            $eligErr = $this->balances->validateEligibility($employeeId, $lt, $startDate, $totalDays);
            if ($eligErr !== null) {
                return ['error' => $eligErr, 'row' => []];
            }

            $leaveTypeId = $lt['id'];
        } elseif ($kind === 'OVERTIME') {
            $endDate = $startDate;
            if ($startTime === null || $endTime === null) {
                return ['error' => 'Jam mulai dan jam selesai lembur wajib diisi.', 'row' => []];
            }
            $hours  = self::calculateHours($startTime, $endTime);
            $maxHrs = 12.0;
            try {
                $maxHrs = (float) service('settings')->get('overtime_max_hours_per_day', $startDate);
            } catch (\Throwable) {
                $maxHrs = 12.0;
            }
            if ($hours <= 0 || $hours > $maxHrs) {
                return ['error' => "Durasi lembur harus antara 0,5 hingga {$maxHrs} jam per hari.", 'row' => []];
            }
            $payload['hours'] = $hours;
        } elseif ($kind === 'ATTENDANCE_CORRECTION') {
            $endDate  = $startDate;
            $corrType = strtoupper(trim((string) ($input['correction_type'] ?? 'CHECK_IN')));
            if (! in_array($corrType, ['CHECK_IN', 'CHECK_OUT'], true) || $startTime === null) {
                return ['error' => 'Jenis koreksi (Masuk/Pulang) dan jam koreksi wajib diisi.', 'row' => []];
            }
            $payload['correction_type'] = $corrType;
        }

        return [
            'error' => null,
            'row'   => [
                'kind'           => $kind,
                'leave_type_id'  => $leaveTypeId,
                'start_date'     => $startDate,
                'end_date'       => $endDate,
                'total_days'     => $totalDays,
                'start_time'     => $startTime,
                'end_time'       => $endTime,
                'reason'         => $reason,
                'attachment_url' => $attachmentPath,
                'payload'        => json_encode($payload, JSON_THROW_ON_ERROR),
            ],
        ];
    }

    public static function calculateHours(string $startTime, string $endTime): float
    {
        $s = new DateTimeImmutable('2000-01-01 ' . $startTime);
        $e = new DateTimeImmutable('2000-01-01 ' . $endTime);
        if ($e <= $s) {
            $e = $e->modify('+1 day');
        }

        return round(($e->getTimestamp() - $s->getTimestamp()) / 3600, 2);
    }

    private function generateRequestNo(): string
    {
        return 'REQ-' . Clock::now()->format('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }
}
