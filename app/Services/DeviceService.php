<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\AuditLogger;
use App\Libraries\Clock;
use App\Libraries\Uuid;
use CodeIgniter\Database\BaseConnection;

/**
 * Device binding. Perangkat pertama milik user otomatis disetujui; perangkat berikutnya PENDING
 * sampai disetujui Admin. Absen dari perangkat PENDING tetap diterima tetapi masuk antrean review.
 */
class DeviceService
{
    public function __construct(
        private readonly BaseConnection $db,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function touch(string $userId, string $fingerprint, ?string $label): ?array
    {
        $fingerprint = trim($fingerprint);

        if ($fingerprint === '' || mb_strlen($fingerprint) > 190) {
            return null;
        }

        $device = $this->db->table('devices')
            ->where('user_id', $userId)
            ->where('device_fingerprint', $fingerprint)
            ->get()->getRowArray();

        if ($device !== null) {
            $this->db->table('devices')->where('id', $device['id'])->update(['last_seen_at' => Clock::nowDb()]);

            return $device;
        }

        $isFirst = $this->db->table('devices')->where('user_id', $userId)->countAllResults() === 0;
        $id      = Uuid::v4();
        $row     = [
            'id'                 => $id,
            'user_id'            => $userId,
            'device_fingerprint' => $fingerprint,
            'label'              => $label === null ? null : mb_substr($label, 0, 100),
            'status'             => $isFirst ? 'APPROVED' : 'PENDING',
            'last_seen_at'       => Clock::nowDb(),
        ];

        $this->db->table('devices')->insert($row);
        $this->audit->log($userId, 'device.register', 'devices', $id, null, ['status' => $row['status'], 'label' => $row['label']]);

        return $row;
    }

    public function setStatus(string $deviceId, string $status, string $actorUserId): bool
    {
        if (! in_array($status, ['APPROVED', 'REVOKED'], true)) {
            return false;
        }

        $device = $this->db->table('devices')->where('id', $deviceId)->get()->getRowArray();

        if ($device === null) {
            return false;
        }

        $this->db->table('devices')->where('id', $deviceId)->update([
            'status'      => $status,
            'approved_by' => $status === 'APPROVED' ? $actorUserId : $device['approved_by'],
        ]);
        $this->audit->log($actorUserId, 'device.' . strtolower($status), 'devices', $deviceId, ['status' => $device['status']], ['status' => $status]);

        return true;
    }
}
