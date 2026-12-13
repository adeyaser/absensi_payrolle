<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\AuditLogger;
use App\Libraries\Clock;
use App\Libraries\Uuid;
use CodeIgniter\Database\BaseConnection;

/**
 * Delegasi persetujuan sementara (tabel `approval_delegations` — database.md §2.5).
 */
class DelegationService
{
    public function __construct(
        private readonly BaseConnection $db,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * Cari delegasi aktif untuk seorang approver pada tanggal tertentu.
     *
     * @return array{approver_id: string, delegated_from: ?string}
     */
    public function resolveApprover(string $originalApproverId, ?string $onDate = null): array
    {
        $date = $onDate ?? Clock::now()->format('Y-m-d');

        $deleg = $this->db->table('approval_delegations d')
            ->select('d.to_employee_id')
            ->join('employees e', 'e.id = d.to_employee_id')
            ->where('d.from_employee_id', $originalApproverId)
            ->where('d.is_active', 1)
            ->where('d.start_date <=', $date)
            ->where('d.end_date >=', $date)
            ->where('e.is_active', 1)
            ->where('e.deleted_at IS NULL', null, false)
            ->orderBy('d.start_date', 'DESC')
            ->limit(1)
            ->get()->getRowArray();

        if ($deleg !== null) {
            return [
                'approver_id'    => $deleg['to_employee_id'],
                'delegated_from' => $originalApproverId,
            ];
        }

        return [
            'approver_id'    => $originalApproverId,
            'delegated_from' => null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listFor(?string $fromEmployeeId = null): array
    {
        $b = $this->db->table('approval_delegations d')
            ->select('d.*, ef.full_name AS from_name, et.full_name AS to_name')
            ->join('employees ef', 'ef.id = d.from_employee_id')
            ->join('employees et', 'et.id = d.to_employee_id')
            ->orderBy('d.is_active', 'DESC')
            ->orderBy('d.start_date', 'DESC');

        if ($fromEmployeeId !== null) {
            $b->where('d.from_employee_id', $fromEmployeeId);
        }

        return $b->get()->getResultArray();
    }

    /**
     * @return array{ok: bool, id?: string, error?: string}
     */
    public function create(string $actorUserId, string $fromEmployeeId, string $toEmployeeId, string $startDate, string $endDate): array
    {
        if ($fromEmployeeId === $toEmployeeId) {
            return ['ok' => false, 'error' => 'Tidak dapat mendelegasikan persetujuan ke diri sendiri.'];
        }

        if ($endDate < $startDate) {
            return ['ok' => false, 'error' => 'Tanggal berakhir harus sama dengan atau setelah tanggal mulai.'];
        }

        $target = $this->db->table('employees')
            ->where('id', $toEmployeeId)
            ->where('is_active', 1)
            ->where('deleted_at IS NULL', null, false)
            ->countAllResults();

        if ($target === 0) {
            return ['ok' => false, 'error' => 'Penerima delegasi tidak ditemukan atau nonaktif.'];
        }

        $id  = Uuid::v4();
        $row = [
            'id'               => $id,
            'from_employee_id' => $fromEmployeeId,
            'to_employee_id'   => $toEmployeeId,
            'start_date'       => $startDate,
            'end_date'         => $endDate,
            'is_active'        => 1,
        ];

        $this->db->table('approval_delegations')->insert($row);
        $this->audit->log($actorUserId, 'delegation.create', 'approval_delegations', $id, null, $row);

        return ['ok' => true, 'id' => $id];
    }

    public function deactivate(string $actorUserId, string $id, ?string $mustBelongToEmployeeId = null): bool
    {
        $row = $this->db->table('approval_delegations')->where('id', $id)->get()->getRowArray();
        if ($row === null) {
            return false;
        }
        if ($mustBelongToEmployeeId !== null && $row['from_employee_id'] !== $mustBelongToEmployeeId) {
            return false;
        }

        $this->db->table('approval_delegations')->where('id', $id)->update(['is_active' => 0]);
        $this->audit->log($actorUserId, 'delegation.deactivate', 'approval_delegations', $id, ['is_active' => 1], ['is_active' => 0]);

        return true;
    }
}
