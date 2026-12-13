<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\AuditLogger;
use App\Libraries\Auth\Acl;
use App\Libraries\Auth\CurrentUser;
use App\Libraries\Clock;
use App\Libraries\FieldCrypto;
use App\Libraries\Uuid;
use CodeIgniter\Database\BaseConnection;

/**
 * CRUD Master Karyawan, hierarki atasan, enkripsi NIK & rekening, import CSV.
 */
class EmployeeService
{
    public const PTKP_OPTIONS = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'];
    public const EMPLOYMENT_STATUSES = ['PERMANENT' => 'Tetap', 'CONTRACT' => 'Kontrak', 'DAILY' => 'Harian', 'INTERN' => 'Magang'];
    public const TAX_METHODS = ['GROSS' => 'Gross', 'NET' => 'Net', 'GROSS_UP' => 'Gross-Up'];

    public function __construct(
        private readonly BaseConnection $db,
        private readonly Acl $acl,
        private readonly FieldCrypto $crypto,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @param array{q?: string, department_id?: string} $filters
     *
     * @return list<array<string, mixed>>
     */
    public function listFor(CurrentUser $actor, array $filters = []): array
    {
        $visibleIds = $this->acl->visibleEmployeeIds($actor, 'employee:view');

        if ($visibleIds === []) {
            return [];
        }

        $builder = $this->db->table('employees e')
            ->select('e.id, e.employee_no, e.full_name, e.email, e.phone, e.department_id, e.position_id, e.manager_id, e.join_date, e.employment_status, e.is_active, d.name AS department_name, p.name AS position_name, m.full_name AS manager_name, u.username, r.code AS role_code, r.name AS role_name')
            ->join('departments d', 'd.id = e.department_id', 'left')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->join('employees m', 'm.id = e.manager_id', 'left')
            ->join('users u', 'u.employee_id = e.id', 'left')
            ->join('roles r', 'r.id = u.role_id', 'left')
            ->where('e.deleted_at IS NULL', null, false)
            ->orderBy('e.employee_no', 'ASC');

        if ($visibleIds !== null) {
            $builder->whereIn('e.id', $visibleIds);
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $builder->groupStart()
                ->like('e.full_name', $q)
                ->orLike('e.employee_no', $q)
                ->orLike('e.email', $q)
                ->groupEnd();
        }

        $dept = trim((string) ($filters['department_id'] ?? ''));
        if ($dept !== '') {
            $builder->where('e.department_id', $dept);
        }

        return $builder->get()->getResultArray();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findFor(CurrentUser $actor, string $id): ?array
    {
        if (! $this->acl->canAccessEmployee($actor, 'employee:view', $id)) {
            return null;
        }

        $row = $this->db->table('employees e')
            ->select('e.*, d.name AS department_name, p.name AS position_name, m.full_name AS manager_name, u.id AS user_id, u.username, u.role_id, r.code AS role_code, r.name AS role_name')
            ->join('departments d', 'd.id = e.department_id', 'left')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->join('employees m', 'm.id = e.manager_id', 'left')
            ->join('users u', 'u.employee_id = e.id', 'left')
            ->join('roles r', 'r.id = u.role_id', 'left')
            ->where('e.id', $id)
            ->where('e.deleted_at IS NULL', null, false)
            ->get()
            ->getRowArray();

        if ($row === null) {
            return null;
        }

        $canSeeSensitive = $actor->scope('employee:view') === 'ALL';

        if ($canSeeSensitive) {
            $row['national_id_masked']     = FieldCrypto::mask($this->crypto->decrypt($row['national_id_enc']));
            $row['bank_account_no_masked'] = FieldCrypto::mask($this->crypto->decrypt($row['bank_account_no_enc']));
        } else {
            // Staf/Atasan melihat data terbatas (tanpa NIK, NPWP, BPJS, rekening bank).
            $row['national_id_masked']     = null;
            $row['bank_account_no_masked'] = null;
            $row['npwp']                   = null;
            $row['bpjs_kes_no']            = null;
            $row['bpjs_tk_no']             = null;
            $row['bank_name']              = null;
            $row['bank_account_name']      = null;
        }

        unset($row['national_id_enc'], $row['bank_account_no_enc']);
        $row['can_see_sensitive'] = $canSeeSensitive;

        return $row;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, id?: string, error?: string}
     */
    public function create(CurrentUser $actor, array $input): array
    {
        $employeeNo = trim((string) ($input['employee_no'] ?? ''));
        if ($this->db->table('employees')->where('employee_no', $employeeNo)->countAllResults() > 0) {
            return ['ok' => false, 'error' => "Nomor karyawan '{$employeeNo}' sudah digunakan."];
        }

        $username = trim((string) ($input['username'] ?? ''));
        $roleCode = strtoupper(trim((string) ($input['role_code'] ?? 'STAFF')));
        $roleRow  = null;

        if ($username !== '') {
            if ($roleCode === 'OWNER' && $actor->roleCode !== 'OWNER') {
                return ['ok' => false, 'error' => 'Hanya Owner yang dapat menetapkan role Owner.'];
            }

            $roleRow = $this->db->table('roles')->where('code', $roleCode)->get()->getRowArray();
            if ($roleRow === null) {
                return ['ok' => false, 'error' => 'Role yang dipilih tidak valid.'];
            }

            if ($this->db->table('users')->where('username', $username)->countAllResults() > 0) {
                return ['ok' => false, 'error' => "Username '{$username}' sudah digunakan."];
            }

            $password = (string) ($input['password'] ?? '');
            $pwErr    = AuthService::passwordPolicyError($password);
            if ($pwErr !== null) {
                return ['ok' => false, 'error' => $pwErr];
            }
        }

        $id   = Uuid::v4();
        $data = $this->buildRow($input, null);
        $data['id'] = $id;

        $this->db->transStart();
        $this->db->table('employees')->insert($data);

        if ($username !== '' && $roleRow !== null) {
            $this->db->table('users')->insert([
                'id'                   => Uuid::v4(),
                'employee_id'          => $id,
                'email'                => $data['email'],
                'username'             => $username,
                'password_hash'        => password_hash((string) $input['password'], PASSWORD_ARGON2ID),
                'role_id'              => $roleRow['id'],
                'is_active'            => 1,
                'must_change_password' => 1,
            ]);
        }

        $this->audit->log($actor->id, 'employee.create', 'employees', $id, null, $data);
        $this->db->transComplete();

        if (! $this->db->transStatus()) {
            return ['ok' => false, 'error' => 'Gagal menyimpan data karyawan. Periksa kembali isian Anda.'];
        }

        return ['ok' => true, 'id' => $id];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, error?: string}
     */
    public function update(CurrentUser $actor, string $id, array $input): array
    {
        $existing = $this->db->table('employees')->where('id', $id)->where('deleted_at IS NULL', null, false)->get()->getRowArray();
        if ($existing === null) {
            return ['ok' => false, 'error' => 'Karyawan tidak ditemukan.'];
        }

        $employeeNo = trim((string) ($input['employee_no'] ?? $existing['employee_no']));
        $dup = $this->db->table('employees')
            ->where('employee_no', $employeeNo)
            ->where('id !=', $id)
            ->countAllResults();
        if ($dup > 0) {
            return ['ok' => false, 'error' => "Nomor karyawan '{$employeeNo}' sudah digunakan karyawan lain."];
        }

        $managerId = $this->nullIfEmpty($input['manager_id'] ?? null);
        if ($managerId !== null) {
            if ($managerId === $id) {
                return ['ok' => false, 'error' => 'Karyawan tidak boleh menjadi atasan bagi dirinya sendiri.'];
            }
            // Cegah siklus hierarki: atasan baru tidak boleh merupakan bawahan dari karyawan ini.
            if (in_array($managerId, $this->acl->teamEmployeeIds($id), true)) {
                return ['ok' => false, 'error' => 'Atasan yang dipilih berada di bawah struktur karyawan ini (hierarki melingkar).'];
            }
        }

        $data = $this->buildRow($input, $existing);

        $this->db->transStart();
        $this->db->table('employees')->where('id', $id)->update($data);
        $this->audit->log($actor->id, 'employee.update', 'employees', $id, $existing, $data);
        $this->db->transComplete();

        if (! $this->db->transStatus()) {
            return ['ok' => false, 'error' => 'Gagal memperbarui data karyawan.'];
        }

        return ['ok' => true];
    }

    /**
     * Soft delete karyawan & nonaktifkan akun loginnya.
     */
    public function delete(CurrentUser $actor, string $id): array
    {
        $existing = $this->db->table('employees')->where('id', $id)->where('deleted_at IS NULL', null, false)->get()->getRowArray();
        if ($existing === null) {
            return ['ok' => false, 'error' => 'Karyawan tidak ditemukan.'];
        }

        if ($actor->employeeId === $id) {
            return ['ok' => false, 'error' => 'Anda tidak dapat menghapus data karyawan Anda sendiri.'];
        }

        $now = Clock::nowDb();
        $this->db->transStart();
        $this->db->table('employees')->where('id', $id)->update(['deleted_at' => $now, 'is_active' => 0]);
        $this->db->table('users')->where('employee_id', $id)->update(['is_active' => 0]);
        $this->audit->log($actor->id, 'employee.delete', 'employees', $id, ['is_active' => $existing['is_active']], ['deleted_at' => $now]);
        $this->db->transComplete();

        return ['ok' => true];
    }

    /**
     * Import CSV karyawan dengan validasi per baris + laporan error (implementation-plan.md Fase 1).
     * Kolom: employee_no,full_name,email,phone,department_code,position_name,join_date,employment_status,ptkp_status
     *
     * @return array{imported: int, errors: list<string>}
     */
    public function importCsv(CurrentUser $actor, string $filePath): array
    {
        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            return ['imported' => 0, 'errors' => ['File CSV tidak dapat dibaca.']];
        }

        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);

            return ['imported' => 0, 'errors' => ['File CSV kosong.']];
        }

        $header = array_map(static fn ($h) => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header);
        $depts  = array_column($this->db->table('departments')->where('deleted_at IS NULL', null, false)->get()->getResultArray(), 'id', 'code');
        $posMap = [];
        foreach ($this->db->table('positions')->get()->getResultArray() as $p) {
            $posMap[strtolower($p['name'])] = $p['id'];
        }

        $imported = 0;
        $errors   = [];
        $lineNo   = 1;

        while (($cols = fgetcsv($handle)) !== false) {
            $lineNo++;
            if (count($cols) === 1 && trim((string) $cols[0]) === '') {
                continue;
            }

            $row = [];
            foreach ($header as $i => $colName) {
                $row[$colName] = isset($cols[$i]) ? trim((string) $cols[$i]) : '';
            }

            $empNo = $row['employee_no'] ?? '';
            $name  = $row['full_name'] ?? '';
            $join  = $row['join_date'] ?? '';

            if ($empNo === '' || $name === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $join)) {
                $errors[] = "Baris {$lineNo}: employee_no, full_name, dan join_date (YYYY-MM-DD) wajib diisi.";
                continue;
            }

            $deptCode = strtoupper($row['department_code'] ?? '');
            $deptId   = $deptCode !== '' ? ($depts[$deptCode] ?? null) : null;
            if ($deptCode !== '' && $deptId === null) {
                $errors[] = "Baris {$lineNo}: kode departemen '{$deptCode}' tidak ditemukan.";
                continue;
            }

            $posName = strtolower($row['position_name'] ?? '');
            $posId   = $posName !== '' ? ($posMap[$posName] ?? null) : null;

            $status = strtoupper($row['employment_status'] ?? 'PERMANENT');
            if (! array_key_exists($status, self::EMPLOYMENT_STATUSES)) {
                $errors[] = "Baris {$lineNo}: employment_status '{$status}' tidak valid.";
                continue;
            }

            $ptkp = strtoupper($row['ptkp_status'] ?? 'TK/0');
            if (! in_array($ptkp, self::PTKP_OPTIONS, true)) {
                $errors[] = "Baris {$lineNo}: ptkp_status '{$ptkp}' tidak valid.";
                continue;
            }

            $res = $this->create($actor, [
                'employee_no'       => $empNo,
                'full_name'         => $name,
                'email'             => $row['email'] ?? null,
                'phone'             => $row['phone'] ?? null,
                'department_id'     => $deptId,
                'position_id'       => $posId,
                'join_date'         => $join,
                'employment_status' => $status,
                'ptkp_status'       => $ptkp,
            ]);

            if ($res['ok']) {
                $imported++;
            } else {
                $errors[] = "Baris {$lineNo}: {$res['error']}";
            }
        }

        fclose($handle);

        return ['imported' => $imported, 'errors' => $errors];
    }

    /**
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $existing
     *
     * @return array<string, mixed>
     */
    private function buildRow(array $input, ?array $existing): array
    {
        $row = [
            'employee_no'       => trim((string) ($input['employee_no'] ?? '')),
            'full_name'         => trim((string) ($input['full_name'] ?? '')),
            'gender'            => $this->nullIfEmpty($input['gender'] ?? null),
            'birth_date'        => $this->nullIfEmpty($input['birth_date'] ?? null),
            'phone'             => $this->nullIfEmpty($input['phone'] ?? null),
            'email'             => $this->nullIfEmpty($input['email'] ?? null),
            'address'           => $this->nullIfEmpty($input['address'] ?? null),
            'department_id'     => $this->nullIfEmpty($input['department_id'] ?? null),
            'position_id'       => $this->nullIfEmpty($input['position_id'] ?? null),
            'manager_id'        => $this->nullIfEmpty($input['manager_id'] ?? null),
            'join_date'         => trim((string) ($input['join_date'] ?? date('Y-m-d'))),
            'employment_status' => strtoupper(trim((string) ($input['employment_status'] ?? 'PERMANENT'))),
            'npwp'              => $this->nullIfEmpty($input['npwp'] ?? null),
            'ptkp_status'       => strtoupper(trim((string) ($input['ptkp_status'] ?? 'TK/0'))),
            'bpjs_kes_no'       => $this->nullIfEmpty($input['bpjs_kes_no'] ?? null),
            'bpjs_tk_no'        => $this->nullIfEmpty($input['bpjs_tk_no'] ?? null),
            'jkk_risk_class'    => (string) ($input['jkk_risk_class'] ?? '0.24'),
            'tax_method'        => strtoupper(trim((string) ($input['tax_method'] ?? 'GROSS'))),
            'bank_name'         => $this->nullIfEmpty($input['bank_name'] ?? null),
            'bank_account_name' => $this->nullIfEmpty($input['bank_account_name'] ?? null),
            'is_active'         => isset($input['is_active']) ? (int) (bool) $input['is_active'] : ($existing !== null ? (int) $existing['is_active'] : 1),
        ];

        // Kolom terenkripsi hanya ditimpa bila diisi baru (agar form edit yang dikosongkan tidak menghapus nilai lama).
        $nik = trim((string) ($input['national_id'] ?? ''));
        if ($nik !== '') {
            $row['national_id_enc'] = $this->crypto->encrypt($nik);
        } elseif ($existing === null) {
            $row['national_id_enc'] = null;
        }

        $bankNo = trim((string) ($input['bank_account_no'] ?? ''));
        if ($bankNo !== '') {
            $row['bank_account_no_enc'] = $this->crypto->encrypt($bankNo);
        } elseif ($existing === null) {
            $row['bank_account_no_enc'] = null;
        }

        return $row;
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $s = trim((string) ($value ?? ''));

        return $s === '' ? null : $s;
    }
}
