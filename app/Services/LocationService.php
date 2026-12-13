<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\AuditLogger;
use App\Libraries\Auth\CurrentUser;
use App\Libraries\Clock;
use App\Libraries\Uuid;
use CodeIgniter\Database\BaseConnection;

/**
 * CRUD Titik Absensi dinamis + penugasan karyawan/departemen + soft delete.
 */
class LocationService
{
    public const RADIUS_MIN = 20;
    public const RADIUS_MAX = 500;

    public function __construct(
        private readonly BaseConnection $db,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAll(): array
    {
        return $this->db->table('attendance_locations')
            ->where('deleted_at IS NULL', null, false)
            ->orderBy('is_active', 'DESC')
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $id): ?array
    {
        $row = $this->db->table('attendance_locations')
            ->where('id', $id)
            ->where('deleted_at IS NULL', null, false)
            ->get()
            ->getRowArray();

        if ($row === null) {
            return null;
        }

        $row['employee_ids'] = array_column(
            $this->db->table('employee_locations')->select('employee_id')->where('location_id', $id)->get()->getResultArray(),
            'employee_id',
        );
        $row['department_ids'] = array_column(
            $this->db->table('department_locations')->select('department_id')->where('location_id', $id)->get()->getResultArray(),
            'department_id',
        );

        return $row;
    }

    /**
     * Titik aktif yang ditugaskan ke karyawan tertentu pada tanggal acuan (database.md §2.3).
     *
     * @return list<array<string, mixed>>
     */
    public function activeForEmployee(string $employeeId, ?string $onDate = null): array
    {
        $date = $onDate ?? Clock::now()->format('Y-m-d');

        return $this->db->query(
            "SELECT l.*
             FROM attendance_locations l
             WHERE l.is_active = 1
               AND l.deleted_at IS NULL
               AND (l.valid_from IS NULL OR l.valid_from <= ?)
               AND (l.valid_until IS NULL OR l.valid_until >= ?)
               AND (
                   l.assign_mode = 'ALL'
                   OR (l.assign_mode = 'SELECTED' AND EXISTS (
                       SELECT 1 FROM employee_locations el
                       WHERE el.location_id = l.id AND el.employee_id = ?
                   ))
                   OR (l.assign_mode = 'DEPARTMENT' AND EXISTS (
                       SELECT 1 FROM department_locations dl
                       JOIN employees e ON e.department_id = dl.department_id
                       WHERE dl.location_id = l.id AND e.id = ?
                   ))
               )
             ORDER BY l.name ASC",
            [$date, $date, $employeeId, $employeeId],
        )->getResultArray();
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, id?: string, error?: string}
     */
    public function create(CurrentUser $actor, array $input): array
    {
        $parsed = $this->validateAndNormalize($input);
        if ($parsed['error'] !== null) {
            return ['ok' => false, 'error' => $parsed['error']];
        }

        $id                  = Uuid::v4();
        $row                 = $parsed['row'];
        $row['id']           = $id;
        $row['created_by']   = $actor->id;

        $this->db->transStart();
        $this->db->table('attendance_locations')->insert($row);
        $this->syncAssignments($id, $row['assign_mode'], $parsed['employee_ids'], $parsed['department_ids']);
        $this->audit->log($actor->id, 'location.create', 'attendance_locations', $id, null, $row);
        $this->db->transComplete();

        return $this->db->transStatus()
            ? ['ok' => true, 'id' => $id]
            : ['ok' => false, 'error' => 'Gagal menyimpan Titik Absensi.'];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, error?: string}
     */
    public function update(CurrentUser $actor, string $id, array $input): array
    {
        $existing = $this->find($id);
        if ($existing === null) {
            return ['ok' => false, 'error' => 'Titik Absensi tidak ditemukan.'];
        }

        $parsed = $this->validateAndNormalize($input);
        if ($parsed['error'] !== null) {
            return ['ok' => false, 'error' => $parsed['error']];
        }

        $row = $parsed['row'];

        $this->db->transStart();
        $this->db->table('attendance_locations')->where('id', $id)->update($row);
        $this->syncAssignments($id, $row['assign_mode'], $parsed['employee_ids'], $parsed['department_ids']);
        $this->audit->log($actor->id, 'location.update', 'attendance_locations', $id, $existing, $row);
        $this->db->transComplete();

        return $this->db->transStatus()
            ? ['ok' => true]
            : ['ok' => false, 'error' => 'Gagal memperbarui Titik Absensi.'];
    }

    /**
     * Soft delete: riwayat absensi di titik ini tetap valid (antislop.md §4).
     */
    public function delete(CurrentUser $actor, string $id): array
    {
        $existing = $this->find($id);
        if ($existing === null) {
            return ['ok' => false, 'error' => 'Titik Absensi tidak ditemukan.'];
        }

        $now = Clock::nowDb();
        $this->db->transStart();
        $this->db->table('attendance_locations')->where('id', $id)->update([
            'is_active'  => 0,
            'deleted_at' => $now,
        ]);
        $this->audit->log($actor->id, 'location.delete', 'attendance_locations', $id, ['is_active' => $existing['is_active']], ['deleted_at' => $now]);
        $this->db->transComplete();

        return ['ok' => true];
    }

    /**
     * @param list<string> $employeeIds
     * @param list<string> $departmentIds
     */
    private function syncAssignments(string $locationId, string $assignMode, array $employeeIds, array $departmentIds): void
    {
        $this->db->table('employee_locations')->where('location_id', $locationId)->delete();
        $this->db->table('department_locations')->where('location_id', $locationId)->delete();

        if ($assignMode === 'SELECTED' && $employeeIds !== []) {
            $batch = array_map(
                static fn (string $empId) => ['employee_id' => $empId, 'location_id' => $locationId],
                array_values(array_unique($employeeIds)),
            );
            $this->db->table('employee_locations')->insertBatch($batch);
        }

        if ($assignMode === 'DEPARTMENT' && $departmentIds !== []) {
            $batch = array_map(
                static fn (string $deptId) => ['department_id' => $deptId, 'location_id' => $locationId],
                array_values(array_unique($departmentIds)),
            );
            $this->db->table('department_locations')->insertBatch($batch);
        }
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{error: ?string, row: array<string, mixed>, employee_ids: list<string>, department_ids: list<string>}
     */
    private function validateAndNormalize(array $input): array
    {
        $name   = trim((string) ($input['name'] ?? ''));
        $lat    = filter_var($input['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
        $lng    = filter_var($input['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
        $radius = filter_var($input['radius_m'] ?? 100, FILTER_VALIDATE_INT);

        if ($name === '' || mb_strlen($name) > 120) {
            return ['error' => 'Nama Titik Absensi wajib diisi (maks. 120 karakter).', 'row' => [], 'employee_ids' => [], 'department_ids' => []];
        }
        if ($lat === false || $lat < -90 || $lat > 90 || $lng === false || $lng < -180 || $lng > 180) {
            return ['error' => 'Koordinat lintang/bujur tidak valid.', 'row' => [], 'employee_ids' => [], 'department_ids' => []];
        }
        if ($radius === false || $radius < self::RADIUS_MIN || $radius > self::RADIUS_MAX) {
            return ['error' => 'Radius harus antara 20 m hingga 500 m.', 'row' => [], 'employee_ids' => [], 'department_ids' => []];
        }

        $validFrom  = trim((string) ($input['valid_from'] ?? '')) ?: null;
        $validUntil = trim((string) ($input['valid_until'] ?? '')) ?: null;
        if ($validFrom !== null && $validUntil !== null && $validUntil < $validFrom) {
            return ['error' => 'Tanggal berakhir harus sama dengan atau setelah tanggal mulai.', 'row' => [], 'employee_ids' => [], 'department_ids' => []];
        }

        $assignMode = strtoupper(trim((string) ($input['assign_mode'] ?? 'SELECTED')));
        if (! in_array($assignMode, ['ALL', 'DEPARTMENT', 'SELECTED'], true)) {
            $assignMode = 'SELECTED';
        }

        $tz = trim((string) ($input['timezone'] ?? 'Asia/Jakarta'));
        if (! in_array($tz, ['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'], true)) {
            $tz = 'Asia/Jakarta';
        }

        $employeeIds   = array_values(array_filter(array_map('strval', (array) ($input['employee_ids'] ?? []))));
        $departmentIds = array_values(array_filter(array_map('strval', (array) ($input['department_ids'] ?? []))));

        return [
            'error'          => null,
            'employee_ids'   => $employeeIds,
            'department_ids' => $departmentIds,
            'row'            => [
                'name'        => $name,
                'address'     => trim((string) ($input['address'] ?? '')) ?: null,
                'latitude'    => number_format((float) $lat, 6, '.', ''),
                'longitude'   => number_format((float) $lng, 6, '.', ''),
                'radius_m'    => $radius,
                'timezone'    => $tz,
                'valid_from'  => $validFrom,
                'valid_until' => $validUntil,
                'assign_mode' => $assignMode,
                'is_active'   => isset($input['is_active']) ? (int) (bool) $input['is_active'] : 0,
            ],
        ];
    }
}
