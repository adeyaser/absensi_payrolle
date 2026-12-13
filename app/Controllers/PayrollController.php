<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\LeaveBalanceService;
use App\Services\PayrollService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

class PayrollController extends BaseController
{
    private function payrollService(): PayrollService
    {
        $db = db_connect();

        return new PayrollService(
            $db,
            new LeaveBalanceService($db, service('settings')),
            service('settings'),
            service('fieldCrypto'),
            service('audit'),
        );
    }

    public function index(): string
    {
        $periods = db_connect()->query(
            'SELECT pp.*, COUNT(ps.id) AS slip_count, COALESCE(SUM(ps.net_pay), 0) AS total_net_pay, COALESCE(SUM(ps.pph21), 0) AS total_pph21
             FROM payroll_periods pp
             LEFT JOIN payslips ps ON ps.period_id = pp.id
             GROUP BY pp.id
             ORDER BY pp.year DESC, pp.month DESC',
        )->getResultArray();

        return $this->render('payroll/index', [
            'pageTitle'  => 'Payroll',
            'activeMenu' => 'payroll',
            'periods'    => $periods,
        ]);
    }

    public function createPeriod(): RedirectResponse
    {
        $year  = (int) $this->request->getPost('year');
        $month = (int) $this->request->getPost('month');
        $start = trim((string) $this->request->getPost('cutoff_start'));
        $end   = trim((string) $this->request->getPost('cutoff_end'));

        $res = $this->payrollService()->createPeriod($this->currentUser(), $year, $month, $start, $end);
        if (! $res['ok']) {
            return redirect()->back()->withInput()->with('error', $res['error']);
        }

        return redirect()->to('/payroll/periods/' . $res['id'])->with('success', 'Periode payroll dibuat.');
    }

    public function showPeriod(string $id): string|RedirectResponse
    {
        $db     = db_connect();
        $period = $db->table('payroll_periods')->where('id', $id)->get()->getRowArray();
        if ($period === null) {
            return redirect()->to('/payroll')->with('error', 'Periode payroll tidak ditemukan.');
        }

        $slips = $db->table('payslips ps')
            ->select('ps.*, e.employee_no, e.full_name, e.ptkp_status, e.tax_method, d.name AS department_name')
            ->join('employees e', 'e.id = ps.employee_id')
            ->join('departments d', 'd.id = e.department_id', 'left')
            ->where('ps.period_id', $id)
            ->orderBy('e.employee_no', 'ASC')
            ->get()->getResultArray();

        return $this->render('payroll/period', [
            'pageTitle'  => sprintf('Payroll %04d-%02d', $period['year'], $period['month']),
            'activeMenu' => 'payroll',
            'period'     => $period,
            'slips'      => $slips,
            'checklist'  => $this->payrollService()->preRunChecklist($period),
        ]);
    }

    public function processPeriod(string $id): RedirectResponse
    {
        $thrMode   = strtoupper(trim((string) $this->request->getPost('thr_mode')));
        $thrManual = preg_replace('/[^\d.]/', '', (string) $this->request->getPost('thr_manual_amount'));
        if (! in_array($thrMode, ['NONE', 'ONE_MONTH', 'ONE_MONTH_PRORATA', 'MANUAL'], true)) {
            $thrMode = 'NONE';
        }

        $res = $this->payrollService()->processPeriod($this->currentUser(), $id, [
            'mode'          => $thrMode,
            'manual_amount' => $thrManual !== '' && is_numeric($thrManual) ? $thrManual : '0',
        ]);
        if (! $res['ok']) {
            return redirect()->back()->with('error', $res['error']);
        }

        return redirect()->to('/payroll/periods/' . $id)->with('success', "Perhitungan payroll selesai untuk {$res['processed']} karyawan.");
    }

    public function transitionPeriod(string $id): RedirectResponse
    {
        $target = (string) $this->request->getPost('target_status');
        $reason = (string) $this->request->getPost('reason');

        $res = $this->payrollService()->transitionPeriod($this->currentUser(), $id, $target, $reason !== '' ? $reason : null);
        if (! $res['ok']) {
            return redirect()->back()->with('error', $res['error']);
        }

        return redirect()->to('/payroll/periods/' . $id)->with('success', "Status periode diperbarui menjadi {$target}.");
    }

    public function exportRecap(string $id): ResponseInterface
    {
        $period = db_connect()->table('payroll_periods')->where('id', $id)->get()->getRowArray();
        if ($period === null) {
            return $this->response->setStatusCode(404)->setBody('Periode tidak ditemukan.');
        }

        $csv      = $this->payrollService()->exportRecapCsv($this->currentUser(), $id);
        $fileName = sprintf('rekap-payroll-%04d-%02d.csv', $period['year'], $period['month']);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"')
            ->setBody($csv);
    }

    public function exportBank(string $id): ResponseInterface
    {
        $period = db_connect()->table('payroll_periods')->where('id', $id)->get()->getRowArray();
        if ($period === null) {
            return $this->response->setStatusCode(404)->setBody('Periode tidak ditemukan.');
        }

        $csv      = $this->payrollService()->exportBankTransferCsv($this->currentUser(), $id);
        $fileName = sprintf('transfer-bank-%04d-%02d.csv', $period['year'], $period['month']);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"')
            ->setBody($csv);
    }

    /** Manajemen komponen gaji per karyawan (permission salary:view / salary:update). */
    public function salaries(): string
    {
        $db         = db_connect();
        $components = $db->table('salary_components')->orderBy('type', 'ASC')->orderBy('code', 'ASC')->get()->getResultArray();
        $employees  = $db->table('employees e')
            ->select('e.id, e.employee_no, e.full_name, e.ptkp_status, e.tax_method, d.name AS department_name')
            ->join('departments d', 'd.id = e.department_id', 'left')
            ->where('e.deleted_at IS NULL', null, false)
            ->where('e.is_active', 1)
            ->orderBy('e.employee_no', 'ASC')
            ->get()->getResultArray();

        $today = date('Y-m-d');
        $salRows = $db->query(
            'SELECT es.employee_id, es.component_id, es.amount
             FROM employee_salary es
             INNER JOIN (
                 SELECT employee_id, component_id, MAX(effective_from) AS eff
                 FROM employee_salary
                 WHERE effective_from <= ? AND (effective_to IS NULL OR effective_to >= ?)
                 GROUP BY employee_id, component_id
             ) latest ON latest.employee_id = es.employee_id AND latest.component_id = es.component_id AND latest.eff = es.effective_from',
            [$today, $today],
        )->getResultArray();

        $salaryMap = [];
        foreach ($salRows as $s) {
            $salaryMap[$s['employee_id']][$s['component_id']] = $s['amount'];
        }

        return $this->render('payroll/salaries', [
            'pageTitle'  => 'Komponen Gaji Karyawan',
            'activeMenu' => 'payroll',
            'employees'  => $employees,
            'components' => $components,
            'salaryMap'  => $salaryMap,
        ]);
    }

    public function saveSalary(string $employeeId): RedirectResponse
    {
        $amounts       = (array) $this->request->getPost('amounts');
        $effectiveFrom = trim((string) $this->request->getPost('effective_from')) ?: date('Y-m-d');

        $res = $this->payrollService()->saveEmployeeSalary($this->currentUser(), $employeeId, $amounts, $effectiveFrom);
        if (! $res['ok']) {
            return redirect()->back()->with('error', $res['error'] ?? 'Gagal menyimpan komponen gaji.');
        }

        return redirect()->to('/payroll/salaries')->with('success', 'Komponen gaji karyawan diperbarui.');
    }

    /** Tambah jenis tunjangan / potongan baru di `salary_components` (permission salary:create). */
    public function createComponent(): RedirectResponse
    {
        $code       = strtoupper(preg_replace('/[^A-Za-z0-9_]/', '_', trim((string) $this->request->getPost('code'))));
        $name       = trim((string) $this->request->getPost('name'));
        $type       = strtoupper(trim((string) $this->request->getPost('type')));
        $calcMethod = strtoupper(trim((string) $this->request->getPost('calc_method')));

        if ($code === '' || mb_strlen($code) > 40 || $name === '' || mb_strlen($name) > 120) {
            return redirect()->back()->withInput()->with('error', 'Kode (maks. 40) dan nama tunjangan/potongan (maks. 120) wajib diisi.');
        }
        if (! in_array($type, ['EARNING', 'DEDUCTION'], true)) {
            return redirect()->back()->withInput()->with('error', 'Jenis harus Pendapatan (Tunjangan) atau Potongan.');
        }
        if (! in_array($calcMethod, ['FIXED', 'PER_ATTENDANCE_DAY'], true)) {
            $calcMethod = 'FIXED';
        }

        $db = db_connect();
        if ($db->table('salary_components')->where('code', $code)->countAllResults() > 0) {
            return redirect()->back()->withInput()->with('error', "Kode komponen '{$code}' sudah digunakan.");
        }

        $id  = \App\Libraries\Uuid::v4();
        $row = [
            'id'           => $id,
            'code'         => $code,
            'name'         => $name,
            'type'         => $type,
            'is_fixed'     => ! empty($this->request->getPost('is_fixed')) ? 1 : 0,
            'is_taxable'   => ! empty($this->request->getPost('is_taxable')) ? 1 : 0,
            'is_bpjs_base' => ($type === 'EARNING' && ! empty($this->request->getPost('is_bpjs_base'))) ? 1 : 0,
            'calc_method'  => $calcMethod,
        ];

        $db->table('salary_components')->insert($row);
        service('audit')->log($this->currentUser()->id, 'salary_component.create', 'salary_components', $id, null, $row);

        return redirect()->to('/payroll/salaries')->with('success', "Komponen '{$name}' berhasil ditambahkan.");
    }

    /** Ubah jenis tunjangan / potongan (permission salary:update). */
    public function updateComponent(string $id): RedirectResponse
    {
        $db       = db_connect();
        $existing = $db->table('salary_components')->where('id', $id)->get()->getRowArray();
        if ($existing === null) {
            return redirect()->to('/payroll/salaries')->with('error', 'Komponen gaji tidak ditemukan.');
        }

        $name       = trim((string) $this->request->getPost('name'));
        $calcMethod = strtoupper(trim((string) $this->request->getPost('calc_method')));

        if ($name === '' || mb_strlen($name) > 120) {
            return redirect()->back()->with('error', 'Nama komponen wajib diisi (maks. 120 karakter).');
        }
        if (! in_array($calcMethod, ['FIXED', 'PER_ATTENDANCE_DAY'], true)) {
            $calcMethod = $existing['calc_method'];
        }

        $update = [
            'name'         => $name,
            'is_fixed'     => ! empty($this->request->getPost('is_fixed')) ? 1 : 0,
            'is_taxable'   => ! empty($this->request->getPost('is_taxable')) ? 1 : 0,
            'is_bpjs_base' => ($existing['type'] === 'EARNING' && ! empty($this->request->getPost('is_bpjs_base'))) ? 1 : 0,
            'calc_method'  => $calcMethod,
        ];

        $db->table('salary_components')->where('id', $id)->update($update);
        service('audit')->log($this->currentUser()->id, 'salary_component.update', 'salary_components', $id, $existing, $update);

        return redirect()->to('/payroll/salaries')->with('success', "Komponen '{$name}' berhasil diperbarui.");
    }

    /** Hapus komponen jika belum pernah dipakai pada riwayat gaji karyawan. */
    public function deleteComponent(string $id): RedirectResponse
    {
        $db       = db_connect();
        $existing = $db->table('salary_components')->where('id', $id)->get()->getRowArray();
        if ($existing === null) {
            return redirect()->to('/payroll/salaries')->with('error', 'Komponen tidak ditemukan.');
        }

        if ($existing['code'] === 'BASIC') {
            return redirect()->back()->with('error', 'Komponen Gaji Pokok (BASIC) tidak boleh dihapus.');
        }

        $usedCount = $db->table('employee_salary')->where('component_id', $id)->countAllResults();
        if ($usedCount > 0) {
            return redirect()->back()->with('error', "Komponen '{$existing['name']}' sudah dipakai oleh {$usedCount} data gaji karyawan sehingga tidak dapat dihapus.");
        }

        $db->table('salary_components')->where('id', $id)->delete();
        service('audit')->log($this->currentUser()->id, 'salary_component.delete', 'salary_components', $id, $existing, null);

        return redirect()->to('/payroll/salaries')->with('success', "Komponen '{$existing['name']}' dihapus.");
    }

    /** Halaman parameter regulasi BPJS & PPh 21 ber-versi (permission regulation:view). */
    public function regulations(): string
    {
        $params = $this->payrollService()->loadRegulationParams(date('Y-m-d'));

        return $this->render('payroll/regulations', [
            'pageTitle'  => 'Parameter Regulasi Payroll',
            'activeMenu' => 'payroll',
            'params'     => $params,
        ]);
    }

    /** Simpan versi baru nominal PTKP & kategori TER (permission regulation:update). */
    public function updatePtkp(): RedirectResponse
    {
        $status        = strtoupper(trim((string) $this->request->getPost('status')));
        $annualRaw     = preg_replace('/[^\d.]/', '', (string) $this->request->getPost('annual_amount'));
        $terCategory   = strtoupper(trim((string) $this->request->getPost('ter_category')));
        $effectiveFrom = trim((string) $this->request->getPost('effective_from')) ?: date('Y-m-d');

        if (! in_array($status, \App\Services\EmployeeService::PTKP_OPTIONS, true)) {
            return redirect()->back()->with('error', 'Status PTKP tidak valid.');
        }
        if ($annualRaw === '' || ! is_numeric($annualRaw) || (float) $annualRaw < 0) {
            return redirect()->back()->with('error', 'Nominal PTKP per tahun tidak valid.');
        }
        if (! in_array($terCategory, ['A', 'B', 'C'], true)) {
            return redirect()->back()->with('error', 'Kategori TER harus A, B, atau C.');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $effectiveFrom)) {
            return redirect()->back()->with('error', 'Tanggal berlaku tidak valid.');
        }

        $annual = number_format((float) $annualRaw, 2, '.', '');
        $db     = db_connect();
        $db->query(
            'INSERT INTO pph21_ptkp (status, effective_from, annual_amount, ter_category) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE annual_amount = VALUES(annual_amount), ter_category = VALUES(ter_category)',
            [$status, $effectiveFrom, $annual, $terCategory],
        );

        service('audit')->log($this->currentUser()->id, 'regulation.ptkp.update', 'pph21_ptkp', $status, null, [
            'effective_from' => $effectiveFrom,
            'annual_amount'  => $annual,
            'ter_category'   => $terCategory,
        ]);

        return redirect()->to('/payroll/regulations')->with('success', "PTKP {$status} (efektif {$effectiveFrom}) berhasil disimpan.");
    }

    /** Simpan versi baru tarif BPJS (permission regulation:update). */
    public function updateBpjs(): RedirectResponse
    {
        $program       = strtoupper(trim((string) $this->request->getPost('program')));
        $employerPct   = filter_var($this->request->getPost('employer_pct'), FILTER_VALIDATE_FLOAT);
        $employeePct   = filter_var($this->request->getPost('employee_pct'), FILTER_VALIDATE_FLOAT);
        $capRaw        = preg_replace('/[^\d.]/', '', (string) $this->request->getPost('wage_cap'));
        $effectiveFrom = trim((string) $this->request->getPost('effective_from')) ?: date('Y-m-d');
        $legalBasis    = trim((string) $this->request->getPost('legal_basis')) ?: null;

        if (! in_array($program, ['KES', 'JHT', 'JP', 'JKK', 'JKM'], true)) {
            return redirect()->back()->with('error', 'Program BPJS tidak valid.');
        }
        if ($employerPct === false || $employeePct === false || $employerPct < 0 || $employeePct < 0 || $employerPct > 100 || $employeePct > 100) {
            return redirect()->back()->with('error', 'Persentase BPJS harus antara 0% hingga 100%.');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $effectiveFrom)) {
            return redirect()->back()->with('error', 'Tanggal berlaku tidak valid.');
        }

        $wageCap = ($capRaw !== '' && is_numeric($capRaw) && (float) $capRaw > 0)
            ? number_format((float) $capRaw, 2, '.', '')
            : null;

        $db       = db_connect();
        $existing = $db->table('bpjs_rates')
            ->where('program', $program)
            ->where('effective_from', $effectiveFrom)
            ->get()->getRowArray();

        $row = [
            'program'        => $program,
            'employer_pct'   => number_format((float) $employerPct, 3, '.', ''),
            'employee_pct'   => number_format((float) $employeePct, 3, '.', ''),
            'wage_cap'       => $wageCap,
            'effective_from' => $effectiveFrom,
            'legal_basis'    => $legalBasis !== null ? mb_substr($legalBasis, 0, 300) : null,
        ];

        if ($existing !== null) {
            $db->table('bpjs_rates')->where('id', $existing['id'])->update($row);
            $id = $existing['id'];
        } else {
            $id = \App\Libraries\Uuid::v4();
            $db->table('bpjs_rates')->insert(['id' => $id] + $row);
        }

        service('audit')->log($this->currentUser()->id, 'regulation.bpjs.update', 'bpjs_rates', $id, $existing, $row);

        return redirect()->to('/payroll/regulations')->with('success', "Tarif BPJS {$program} (efektif {$effectiveFrom}) berhasil disimpan.");
    }

    /** Simpan parameter umum payroll (lembur, biaya jabatan, surcharge non-NPWP, pembulatan, skema pajak). */
    public function updatePayrollSettings(): RedirectResponse
    {
        $divisor      = filter_var($this->request->getPost('overtime_divisor'), FILTER_VALIDATE_INT);
        $biayaPct     = filter_var($this->request->getPost('biaya_jabatan_pct'), FILTER_VALIDATE_FLOAT);
        $biayaMax     = filter_var(preg_replace('/[^\d]/', '', (string) $this->request->getPost('biaya_jabatan_max_year')), FILTER_VALIDATE_INT);
        $surchargePct = filter_var($this->request->getPost('non_npwp_surcharge_pct'), FILTER_VALIDATE_FLOAT);
        $rounding     = filter_var($this->request->getPost('payroll_rounding_unit'), FILTER_VALIDATE_INT);
        $taxMethod    = strtoupper(trim((string) $this->request->getPost('default_tax_method')));
        $absentDed    = ! empty($this->request->getPost('absent_deduction_enabled'));
        $lateDed      = ! empty($this->request->getPost('late_deduction_enabled'));
        $lateAmt      = filter_var(preg_replace('/[^\d.]/', '', (string) $this->request->getPost('late_deduction_amount')), FILTER_VALIDATE_FLOAT);
        $permitDed    = ! empty($this->request->getPost('permit_deduction_enabled'));
        $fixedDays    = filter_var($this->request->getPost('fixed_work_days_per_month'), FILTER_VALIDATE_INT);
        $effective    = trim((string) $this->request->getPost('effective_from')) ?: date('Y-m-d');

        if ($divisor === false || $divisor < 1 || $divisor > 500) {
            return redirect()->back()->with('error', 'Pembagi jam lembur harus antara 1 hingga 500 (standar: 173).');
        }
        if ($biayaPct === false || $biayaPct < 0 || $biayaPct > 50 || $biayaMax === false || $biayaMax < 0) {
            return redirect()->back()->with('error', 'Parameter biaya jabatan tidak valid.');
        }
        if ($surchargePct === false || $surchargePct < 0 || $surchargePct > 100) {
            return redirect()->back()->with('error', 'Surcharge non-NPWP harus antara 0% hingga 100%.');
        }
        if ($rounding === false || ! in_array($rounding, [1, 10, 100, 1000], true)) {
            return redirect()->back()->with('error', 'Pembulatan rupiah harus 1, 10, 100, atau 1000.');
        }
        if (! in_array($taxMethod, ['GROSS', 'NET', 'GROSS_UP'], true)) {
            return redirect()->back()->with('error', 'Skema pajak default tidak valid.');
        }
        if ($fixedDays === false || $fixedDays < 0 || $fixedDays > 31) {
            return redirect()->back()->with('error', 'Hari kerja periode tetap harus antara 0 (otomatis) hingga 31.');
        }

        $settings = service('settings');
        $updates  = [
            'overtime_divisor'          => $divisor,
            'biaya_jabatan_pct'         => round((float) $biayaPct, 2),
            'biaya_jabatan_max_year'    => $biayaMax,
            'non_npwp_surcharge'        => round((float) $surchargePct / 100, 4),
            'payroll_rounding_unit'     => $rounding,
            'default_tax_method'        => $taxMethod,
            'absent_deduction_enabled'  => $absentDed,
            'late_deduction_enabled'    => $lateDed,
            'late_deduction_amount'     => max(0, (float) ($lateAmt !== false ? $lateAmt : 0)),
            'permit_deduction_enabled'  => $permitDed,
            'fixed_work_days_per_month' => $fixedDays,
        ];

        foreach ($updates as $k => $v) {
            $settings->put($k, $v, $effective);
        }

        service('audit')->log($this->currentUser()->id, 'regulation.settings.update', 'payroll_settings', $effective, null, $updates);

        return redirect()->to('/payroll/regulations')->with('success', "Parameter umum payroll (efektif {$effective}) berhasil disimpan.");
    }

    /** Simpan aturan lembur perusahaan (mode PP35/flat, pengali jam, batas jam/hari). */
    public function updateOvertimeSettings(): RedirectResponse
    {
        $mode      = strtoupper(trim((string) $this->request->getPost('overtime_mode')));
        $divisor   = filter_var($this->request->getPost('overtime_divisor'), FILTER_VALIDATE_INT);
        $flatWd    = filter_var(preg_replace('/[^\d.]/', '', (string) $this->request->getPost('overtime_flat_rate_workday')), FILTER_VALIDATE_FLOAT);
        $flatHol   = filter_var(preg_replace('/[^\d.]/', '', (string) $this->request->getPost('overtime_flat_rate_holiday')), FILTER_VALIDATE_FLOAT);
        $wdFirst   = filter_var($this->request->getPost('overtime_mult_workday_first'), FILTER_VALIDATE_FLOAT);
        $wdNext    = filter_var($this->request->getPost('overtime_mult_workday_next'), FILTER_VALIDATE_FLOAT);
        $hol18     = filter_var($this->request->getPost('overtime_mult_holiday_1_8'), FILTER_VALIDATE_FLOAT);
        $hol9      = filter_var($this->request->getPost('overtime_mult_holiday_9'), FILTER_VALIDATE_FLOAT);
        $hol10     = filter_var($this->request->getPost('overtime_mult_holiday_10_plus'), FILTER_VALIDATE_FLOAT);
        $maxHrs    = filter_var($this->request->getPost('overtime_max_hours_per_day'), FILTER_VALIDATE_FLOAT);
        $effective = trim((string) $this->request->getPost('effective_from')) ?: date('Y-m-d');

        if (! in_array($mode, ['PP35_FORMULA', 'FLAT_HOURLY', 'FLAT_PER_DAY'], true)) {
            return redirect()->back()->with('error', 'Mode perhitungan lembur tidak valid.');
        }
        if ($divisor === false || $divisor < 1 || $divisor > 500) {
            return redirect()->back()->with('error', 'Pembagi jam lembur harus antara 1 hingga 500.');
        }
        if ($maxHrs === false || $maxHrs < 1 || $maxHrs > 24) {
            return redirect()->back()->with('error', 'Batas jam lembur per hari harus antara 1 hingga 24 jam.');
        }

        $updates = [
            'overtime_mode'                 => $mode,
            'overtime_divisor'              => $divisor,
            'overtime_flat_rate_workday'    => max(0, (float) ($flatWd !== false ? $flatWd : 0)),
            'overtime_flat_rate_holiday'    => max(0, (float) ($flatHol !== false ? $flatHol : 0)),
            'overtime_mult_workday_first'   => max(0, (float) ($wdFirst !== false ? $wdFirst : 1.5)),
            'overtime_mult_workday_next'    => max(0, (float) ($wdNext !== false ? $wdNext : 2.0)),
            'overtime_mult_holiday_1_8'     => max(0, (float) ($hol18 !== false ? $hol18 : 2.0)),
            'overtime_mult_holiday_9'       => max(0, (float) ($hol9 !== false ? $hol9 : 3.0)),
            'overtime_mult_holiday_10_plus' => max(0, (float) ($hol10 !== false ? $hol10 : 4.0)),
            'overtime_max_hours_per_day'    => round((float) $maxHrs, 1),
        ];

        $settings = service('settings');
        foreach ($updates as $k => $v) {
            $settings->put($k, $v, $effective);
        }

        service('audit')->log($this->currentUser()->id, 'regulation.overtime.update', 'payroll_settings', $effective, null, $updates);

        return redirect()->to('/payroll/regulations')->with('success', "Pengaturan upah lembur (efektif {$effective}) berhasil disimpan.");
    }

    /** Tambah lapisan progresif Pasal 17 (ber-versi effective_from). */
    public function addBracket(): RedirectResponse
    {
        $lowerRaw  = preg_replace('/[^\d.]/', '', (string) $this->request->getPost('lower_bound'));
        $upperRaw  = preg_replace('/[^\d.]/', '', (string) $this->request->getPost('upper_bound'));
        $ratePct   = filter_var($this->request->getPost('rate_pct'), FILTER_VALIDATE_FLOAT);
        $effective = trim((string) $this->request->getPost('effective_from')) ?: date('Y-m-d');

        if ($lowerRaw === '' || ! is_numeric($lowerRaw) || $ratePct === false || $ratePct < 0 || $ratePct > 100) {
            return redirect()->back()->with('error', 'Batas bawah PKP dan tarif (%) wajib valid.');
        }

        $lower = number_format((float) $lowerRaw, 2, '.', '');
        $upper = ($upperRaw !== '' && is_numeric($upperRaw) && (float) $upperRaw > (float) $lowerRaw)
            ? number_format((float) $upperRaw, 2, '.', '')
            : null;

        db_connect()->table('pph21_brackets')->insert([
            'lower_bound'    => $lower,
            'upper_bound'    => $upper,
            'rate_pct'       => number_format((float) $ratePct, 2, '.', ''),
            'effective_from' => $effective,
        ]);

        service('audit')->log($this->currentUser()->id, 'regulation.bracket.create', 'pph21_brackets', $effective, null, [
            'lower_bound' => $lower, 'upper_bound' => $upper, 'rate_pct' => $ratePct,
        ]);

        return redirect()->to('/payroll/regulations')->with('success', "Lapisan progresif Pasal 17 ({$ratePct}%) disimpan.");
    }

    /** Simulasi perhitungan gaji (NET / GROSS / GROSS_UP) memakai PayrollEngine & parameter regulasi aktif. */
    public function simulator(): string
    {
        $employees = db_connect()->table('employees e')
            ->select('e.id, e.employee_no, e.full_name, d.name AS department_name')
            ->join('departments d', 'd.id = e.department_id', 'left')
            ->where('e.deleted_at IS NULL', null, false)
            ->where('e.is_active', 1)
            ->orderBy('e.employee_no', 'ASC')
            ->get()->getResultArray();

        $input  = $this->readSimulatorInput();
        $result = $this->runSimulation($input);

        return $this->render('payroll/simulator', [
            'pageTitle'  => 'Simulasi Perhitungan Gaji',
            'activeMenu' => 'payroll',
            'employees'  => $employees,
            'input'      => $input,
            'result'     => $result,
            'ptkpList'   => \App\Services\EmployeeService::PTKP_OPTIONS,
        ]);
    }

    /** Cetak / simpan PDF slip gaji dari hasil simulasi (tidak menyimpan ke DB). */
    public function simulatorPrint(): string
    {
        $input  = $this->readSimulatorInput();
        $calc   = $this->runSimulation($input);
        $ym     = explode('-', $input['period_ym']);
        $year   = (int) ($ym[0] ?? date('Y'));
        $month  = (int) ($ym[1] ?? date('n'));

        $slip = array_merge($calc, [
            'id'                => 'simulasi',
            'year'              => $year,
            'month'             => $month,
            'cutoff_start'      => sprintf('%04d-%02d-01', $year, $month),
            'cutoff_end'        => date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $month))),
            'period_status'     => 'SIMULASI',
            'employee_no'       => $input['employee_no'],
            'full_name'         => $input['full_name'],
            'department_name'   => $input['department_name'],
            'position_name'     => $input['position_name'],
            'ptkp_status'       => $input['ptkp_status'],
            'tax_method'        => $input['tax_method'],
            'jkk_risk_class'    => $input['jkk_risk_class'],
            'bank_name'         => $input['bank_name'],
            'bank_account_no'   => $input['bank_account_no'],
            'bank_account_name' => $input['bank_account_name'] !== '' ? $input['bank_account_name'] : $input['full_name'],
        ]);

        $regParams = $this->payrollService()->loadRegulationParams(date('Y-m-d'));

        return view('payslips/print', [
            'slip'      => $slip,
            'items'     => $calc['items'],
            'snapshot'  => $calc['calc_snapshot'],
            'bpjsRates' => $regParams['bpjs_rates'],
            'branding'  => $this->branding(),
            'isSim'     => true,
        ]);
    }

    /** @return array<string, mixed> */
    private function readSimulatorInput(): array
    {
        $isPost = $this->request->getMethod() === 'POST';
        $src    = $isPost ? $this->request->getPost() : $this->request->getGet();
        $num    = static fn (string $k, string $def): string => ($v = preg_replace('/[^\d.]/', '', (string) ($src[$k] ?? ''))) !== '' && is_numeric($v) ? $v : $def;

        $regParams   = $this->payrollService()->loadRegulationParams(date('Y-m-d'));
        $defWorkDays = (int) ($regParams['fixed_work_days_per_month'] ?? 0) > 0 ? (string) $regParams['fixed_work_days_per_month'] : '22';

        // Muat data karyawan dari DB bila employee_id dipilih (atau karyawan aktif pertama pada kunjungan GET awal)
        $db         = db_connect();
        $employeeId = trim((string) ($src['employee_id'] ?? ''));
        $emp        = null;

        if ($employeeId !== '') {
            $emp = $db->table('employees e')
                ->select('e.*, d.name AS department_name, p.name AS position_name')
                ->join('departments d', 'd.id = e.department_id', 'left')
                ->join('positions p', 'p.id = e.position_id', 'left')
                ->where('e.id', $employeeId)
                ->where('e.deleted_at IS NULL', null, false)
                ->get()->getRowArray();
        } elseif (! $isPost) {
            $emp = $db->table('employees e')
                ->select('e.*, d.name AS department_name, p.name AS position_name')
                ->join('departments d', 'd.id = e.department_id', 'left')
                ->join('positions p', 'p.id = e.position_id', 'left')
                ->where('e.deleted_at IS NULL', null, false)
                ->where('e.is_active', 1)
                ->orderBy('e.employee_no', 'ASC')
                ->limit(1)
                ->get()->getRowArray();
        }

        // Default dari karyawan terpilih (dipakai saat GET ?employee_id=... atau pertama buka halaman)
        $empDefaults = [
            'employee_id'     => $emp['id'] ?? '',
            'full_name'       => $emp['full_name'] ?? 'Contoh Karyawan',
            'employee_no'     => $emp['employee_no'] ?? 'SIM-001',
            'department_name' => $emp['department_name'] ?? '-',
            'position_name'   => $emp['position_name'] ?? '-',
            'bank_name'       => $emp['bank_name'] ?? '',
            'bank_account_no' => ! empty($emp['bank_account_no_enc']) ? (service('fieldCrypto')->decrypt($emp['bank_account_no_enc']) ?? '') : '',
            'bank_account_name' => $emp['bank_account_name'] ?? ($emp['full_name'] ?? ''),
            'ptkp_status'     => $emp['ptkp_status'] ?? 'TK/0',
            'tax_method'      => 'NET',
            'has_npwp'        => ! empty($emp['npwp']),
            'jkk_risk_class'  => isset($emp['jkk_risk_class']) ? (string) $emp['jkk_risk_class'] : '0.24',
            'basic_salary'    => '8000000',
            'fixed_allowance' => '1500000',
            'non_fixed_allow' => '660000',
            'other_deduction' => '0',
            'thr_service_mos' => 12,
        ];

        if ($emp !== null) {
            $joinDt = new \DateTimeImmutable((string) $emp['join_date']);
            $diff   = $joinDt->diff(new \DateTimeImmutable('today'));
            $empDefaults['thr_service_mos'] = $diff->invert ? 0 : (($diff->y * 12) + $diff->m);

            $today   = date('Y-m-d');
            $salRows = $db->query(
                'SELECT sc.code, sc.type, sc.is_fixed, sc.calc_method, es.amount
                 FROM employee_salary es
                 JOIN salary_components sc ON sc.id = es.component_id
                 INNER JOIN (
                     SELECT component_id, MAX(effective_from) AS eff
                     FROM employee_salary
                     WHERE employee_id = ? AND effective_from <= ? AND (effective_to IS NULL OR effective_to >= ?)
                     GROUP BY component_id
                 ) latest ON latest.component_id = es.component_id AND latest.eff = es.effective_from
                 WHERE es.employee_id = ?',
                [$emp['id'], $today, $today, $emp['id']],
            )->getResultArray();

            if ($salRows !== []) {
                $basic = 0.0;
                $fixed = 0.0;
                $nonFx = 0.0;
                $ded   = 0.0;
                foreach ($salRows as $sr) {
                    $amt = (float) $sr['amount'];
                    if ($sr['type'] === 'DEDUCTION') {
                        $ded += $amt;
                    } elseif ($sr['code'] === 'BASIC') {
                        $basic += $amt;
                    } elseif ((bool) $sr['is_fixed']) {
                        $fixed += $amt;
                    } else {
                        $nonFx += $sr['calc_method'] === 'PER_ATTENDANCE_DAY' ? ($amt * (int) $defWorkDays) : $amt;
                    }
                }
                $empDefaults['basic_salary']    = (string) (int) round($basic);
                $empDefaults['fixed_allowance'] = (string) (int) round($fixed);
                $empDefaults['non_fixed_allow'] = (string) (int) round($nonFx);
                $empDefaults['other_deduction'] = (string) (int) round($ded);
            }
        }

        $workDays = max(1, (int) $num('work_days', $defWorkDays));

        return [
            'employee_id'       => $empDefaults['employee_id'],
            'full_name'         => $empDefaults['full_name'],
            'employee_no'       => $empDefaults['employee_no'],
            'department_name'   => $empDefaults['department_name'],
            'position_name'     => $empDefaults['position_name'],
            'bank_name'         => $isPost ? trim((string) ($src['bank_name'] ?? '')) : $empDefaults['bank_name'],
            'bank_account_no'   => $isPost ? trim((string) ($src['bank_account_no'] ?? '')) : $empDefaults['bank_account_no'],
            'bank_account_name' => $isPost ? trim((string) ($src['bank_account_name'] ?? '')) : $empDefaults['bank_account_name'],
            'period_ym'         => preg_match('/^\d{4}-\d{2}$/', (string) ($src['period_ym'] ?? '')) ? (string) $src['period_ym'] : date('Y-m'),
            'tax_method'        => in_array(strtoupper((string) ($src['tax_method'] ?? $empDefaults['tax_method'])), ['GROSS', 'NET', 'GROSS_UP'], true) ? strtoupper((string) ($src['tax_method'] ?? $empDefaults['tax_method'])) : 'NET',
            'ptkp_status'       => in_array(strtoupper((string) ($src['ptkp_status'] ?? $empDefaults['ptkp_status'])), \App\Services\EmployeeService::PTKP_OPTIONS, true) ? strtoupper((string) ($src['ptkp_status'] ?? $empDefaults['ptkp_status'])) : 'TK/0',
            'has_npwp'          => $isPost ? (bool) ($src['has_npwp'] ?? false) : $empDefaults['has_npwp'],
            'is_december'       => ! empty($src['is_december']),
            'jkk_risk_class'    => $num('jkk_risk_class', $empDefaults['jkk_risk_class']),
            'basic_salary'      => $num('basic_salary', $empDefaults['basic_salary']),
            'fixed_allowance'   => $num('fixed_allowance', $empDefaults['fixed_allowance']),
            'non_fixed_allow'   => $num('non_fixed_allow', $empDefaults['non_fixed_allow']),
            'bonus'             => $num('bonus', '0'),
            'thr_mode'          => in_array(strtoupper((string) ($src['thr_mode'] ?? 'NONE')), ['NONE', 'ONE_MONTH', 'ONE_MONTH_PRORATA', 'MANUAL'], true) ? strtoupper((string) ($src['thr_mode'] ?? 'NONE')) : 'NONE',
            'thr_manual_amount' => $num('thr_manual_amount', '0'),
            'thr_service_mos'   => max(0, (int) $num('thr_service_mos', (string) $empDefaults['thr_service_mos'])),
            'other_deduction'   => $num('other_deduction', $empDefaults['other_deduction']),
            'ot_workday_hrs'    => $num('ot_workday_hrs', '0'),
            'ot_holiday_hrs'    => $num('ot_holiday_hrs', '0'),
            'work_days'         => $workDays,
            'active_work_days'  => max(0, min($workDays, (int) $num('active_work_days', (string) $workDays))),
            'absent_days'       => max(0, (int) $num('absent_days', '0')),
        ];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    private function runSimulation(array $input): array
    {
        $params     = $this->payrollService()->loadRegulationParams(date('Y-m-d'));
        $components = [
            ['code' => 'BASIC', 'name' => 'Gaji Pokok', 'type' => 'EARNING', 'is_fixed' => true, 'is_taxable' => true, 'is_bpjs_base' => true, 'calc_method' => 'FIXED', 'amount' => $input['basic_salary']],
        ];

        if ((float) $input['fixed_allowance'] > 0) {
            $components[] = ['code' => 'FIXED_ALLOW', 'name' => 'Tunjangan Tetap', 'type' => 'EARNING', 'is_fixed' => true, 'is_taxable' => true, 'is_bpjs_base' => true, 'calc_method' => 'FIXED', 'amount' => $input['fixed_allowance']];
        }
        if ((float) $input['non_fixed_allow'] > 0) {
            $components[] = ['code' => 'NON_FIXED', 'name' => 'Tunjangan Makan / Transport', 'type' => 'EARNING', 'is_fixed' => false, 'is_taxable' => true, 'is_bpjs_base' => false, 'calc_method' => 'FIXED', 'amount' => $input['non_fixed_allow']];
        }
        if ((float) $input['bonus'] > 0) {
            $components[] = ['code' => 'BONUS', 'name' => 'Bonus / THR', 'type' => 'EARNING', 'is_fixed' => false, 'is_taxable' => true, 'is_bpjs_base' => false, 'calc_method' => 'FIXED', 'amount' => $input['bonus']];
        }
        if ((float) $input['other_deduction'] > 0) {
            $components[] = ['code' => 'OTHER_DED', 'name' => 'Potongan Lain', 'type' => 'DEDUCTION', 'is_fixed' => true, 'is_taxable' => false, 'is_bpjs_base' => false, 'calc_method' => 'FIXED', 'amount' => $input['other_deduction']];
        }

        $overtimes = [];
        if ((float) $input['ot_workday_hrs'] > 0) {
            $overtimes[] = ['hours' => $input['ot_workday_hrs'], 'day_type' => 'WORKDAY'];
        }
        if ((float) $input['ot_holiday_hrs'] > 0) {
            $overtimes[] = ['hours' => $input['ot_holiday_hrs'], 'day_type' => 'HOLIDAY'];
        }

        return \App\Libraries\Payroll\PayrollEngine::calculatePayslip([
            'work_days'             => $input['work_days'],
            'active_work_days'      => $input['active_work_days'],
            'present_days'          => max(0, $input['active_work_days'] - $input['absent_days']),
            'absent_days'           => $input['absent_days'],
            'components'            => $components,
            'overtime_records'      => $overtimes,
            'thr'                   => [
                'mode'           => $input['thr_mode'],
                'manual_amount'  => $input['thr_manual_amount'],
                'service_months' => $input['thr_service_mos'],
            ],
            'jkk_risk_class'        => $input['jkk_risk_class'],
            'ptkp_status'           => $input['ptkp_status'],
            'tax_method'            => $input['tax_method'],
            'npwp'                  => $input['has_npwp'] ? '00.000.000.0-000.000' : null,
            'is_december_or_resign' => $input['is_december'],
        ], $params);
    }
}
