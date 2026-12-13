<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Clock;
use App\Libraries\Uuid;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Manajemen Master Data organisasi & kalender: Departemen, Jabatan, Hari Libur, Jenis Cuti/Izin.
 */
class MasterController extends BaseController
{
    public function index(): string
    {
        $db  = db_connect();
        $tab = (string) ($this->request->getGet('tab') ?: 'departments');
        if (! in_array($tab, ['departments', 'positions', 'holidays', 'leave_types'], true)) {
            $tab = 'departments';
        }

        return $this->render('masters/index', [
            'pageTitle'   => 'Master Data',
            'activeMenu'  => 'masters',
            'tab'         => $tab,
            'departments' => $db->table('departments')->where('deleted_at IS NULL', null, false)->orderBy('code', 'ASC')->get()->getResultArray(),
            'positions'   => $db->table('positions')->orderBy('level', 'DESC')->orderBy('name', 'ASC')->get()->getResultArray(),
            'holidays'    => $db->table('holidays')->orderBy('holiday_date', 'DESC')->get()->getResultArray(),
            'leaveTypes'  => $db->table('leave_types')->orderBy('name', 'ASC')->get()->getResultArray(),
        ]);
    }

    // ---- Departemen ----
    public function storeDepartment(): RedirectResponse
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', trim((string) $this->request->getPost('code'))));
        $name = trim((string) $this->request->getPost('name'));

        if ($code === '' || mb_strlen($code) > 30 || $name === '' || mb_strlen($name) > 120) {
            return redirect()->to('/masters?tab=departments')->with('error', 'Kode (maks. 30) dan nama departemen (maks. 120) wajib diisi.');
        }

        $db = db_connect();
        if ($db->table('departments')->where('code', $code)->countAllResults() > 0) {
            return redirect()->to('/masters?tab=departments')->with('error', "Kode departemen '{$code}' sudah digunakan.");
        }

        $id = Uuid::v4();
        $db->table('departments')->insert(['id' => $id, 'code' => $code, 'name' => $name]);
        service('audit')->log($this->currentUser()->id, 'master.department.create', 'departments', $id, null, ['code' => $code, 'name' => $name]);

        return redirect()->to('/masters?tab=departments')->with('success', "Departemen '{$name}' ditambahkan.");
    }

    public function deleteDepartment(string $id): RedirectResponse
    {
        $db  = db_connect();
        $row = $db->table('departments')->where('id', $id)->where('deleted_at IS NULL', null, false)->get()->getRowArray();
        if ($row === null) {
            return redirect()->to('/masters?tab=departments')->with('error', 'Departemen tidak ditemukan.');
        }

        $now = Clock::nowDb();
        $db->table('departments')->where('id', $id)->update(['deleted_at' => $now]);
        service('audit')->log($this->currentUser()->id, 'master.department.delete', 'departments', $id, $row, ['deleted_at' => $now]);

        return redirect()->to('/masters?tab=departments')->with('success', "Departemen '{$row['name']}' diarsipkan.");
    }

    // ---- Jabatan ----
    public function storePosition(): RedirectResponse
    {
        $name  = trim((string) $this->request->getPost('name'));
        $level = filter_var($this->request->getPost('level'), FILTER_VALIDATE_INT);

        if ($name === '' || mb_strlen($name) > 120 || $level === false || $level < 1 || $level > 20) {
            return redirect()->to('/masters?tab=positions')->with('error', 'Nama jabatan wajib diisi dan level harus antara 1–20.');
        }

        $id = Uuid::v4();
        db_connect()->table('positions')->insert(['id' => $id, 'name' => $name, 'level' => $level]);
        service('audit')->log($this->currentUser()->id, 'master.position.create', 'positions', $id, null, ['name' => $name, 'level' => $level]);

        return redirect()->to('/masters?tab=positions')->with('success', "Jabatan '{$name}' ditambahkan.");
    }

    public function deletePosition(string $id): RedirectResponse
    {
        $db  = db_connect();
        $row = $db->table('positions')->where('id', $id)->get()->getRowArray();
        if ($row === null) {
            return redirect()->to('/masters?tab=positions')->with('error', 'Jabatan tidak ditemukan.');
        }

        if ($db->table('employees')->where('position_id', $id)->countAllResults() > 0) {
            return redirect()->to('/masters?tab=positions')->with('error', "Jabatan '{$row['name']}' masih dipakai oleh karyawan.");
        }

        $db->table('positions')->where('id', $id)->delete();
        service('audit')->log($this->currentUser()->id, 'master.position.delete', 'positions', $id, $row, null);

        return redirect()->to('/masters?tab=positions')->with('success', "Jabatan '{$row['name']}' dihapus.");
    }

    // ---- Hari Libur Nasional & Cuti Bersama ----
    public function storeHoliday(): RedirectResponse
    {
        $date         = trim((string) $this->request->getPost('holiday_date'));
        $name         = trim((string) $this->request->getPost('name'));
        $isJointLeave = ! empty($this->request->getPost('is_joint_leave')) ? 1 : 0;

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $name === '' || mb_strlen($name) > 120) {
            return redirect()->to('/masters?tab=holidays')->with('error', 'Tanggal (YYYY-MM-DD) dan nama hari libur wajib diisi.');
        }

        db_connect()->query(
            'INSERT INTO holidays (holiday_date, name, is_joint_leave) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE name = VALUES(name), is_joint_leave = VALUES(is_joint_leave)',
            [$date, $name, $isJointLeave],
        );
        service('audit')->log($this->currentUser()->id, 'master.holiday.upsert', 'holidays', $date, null, ['name' => $name, 'is_joint_leave' => $isJointLeave]);

        return redirect()->to('/masters?tab=holidays')->with('success', "Hari libur '{$name}' ({$date}) disimpan.");
    }

    public function deleteHoliday(string $date): RedirectResponse
    {
        db_connect()->table('holidays')->where('holiday_date', $date)->delete();
        service('audit')->log($this->currentUser()->id, 'master.holiday.delete', 'holidays', $date);

        return redirect()->to('/masters?tab=holidays')->with('success', "Hari libur {$date} dihapus.");
    }

    // ---- Jenis Cuti & Izin ----
    public function storeLeaveType(): RedirectResponse
    {
        $code      = strtoupper(preg_replace('/[^A-Za-z0-9_]/', '_', trim((string) $this->request->getPost('code'))));
        $name      = trim((string) $this->request->getPost('name'));
        $quotaRaw  = trim((string) $this->request->getPost('default_quota_days'));
        $minMonths = filter_var($this->request->getPost('min_service_months'), FILTER_VALIDATE_INT);

        if ($code === '' || mb_strlen($code) > 30 || $name === '' || mb_strlen($name) > 100) {
            return redirect()->to('/masters?tab=leave_types')->with('error', 'Kode (maks. 30) dan nama jenis cuti/izin wajib diisi.');
        }

        $quota = ($quotaRaw !== '' && is_numeric($quotaRaw) && (float) $quotaRaw >= 0) ? round((float) $quotaRaw, 1) : null;
        $db    = db_connect();

        if ($db->table('leave_types')->where('code', $code)->countAllResults() > 0) {
            return redirect()->to('/masters?tab=leave_types')->with('error', "Kode jenis cuti '{$code}' sudah digunakan.");
        }

        $id  = Uuid::v4();
        $row = [
            'id'                  => $id,
            'code'                => $code,
            'name'                => $name,
            'default_quota_days'  => $quota,
            'is_paid'             => ! empty($this->request->getPost('is_paid')) ? 1 : 0,
            'requires_attachment' => ! empty($this->request->getPost('requires_attachment')) ? 1 : 0,
            'deducts_balance'     => ! empty($this->request->getPost('deducts_balance')) ? 1 : 0,
            'min_service_months'  => ($minMonths !== false && $minMonths >= 0) ? $minMonths : 0,
        ];

        $db->table('leave_types')->insert($row);
        service('audit')->log($this->currentUser()->id, 'master.leave_type.create', 'leave_types', $id, null, $row);

        return redirect()->to('/masters?tab=leave_types')->with('success', "Jenis cuti/izin '{$name}' ditambahkan.");
    }
}
