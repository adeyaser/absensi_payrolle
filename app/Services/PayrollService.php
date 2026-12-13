<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\AuditLogger;
use App\Libraries\Auth\CurrentUser;
use App\Libraries\Clock;
use App\Libraries\FieldCrypto;
use App\Libraries\Payroll\PayrollEngine;
use App\Libraries\Settings;
use App\Libraries\Uuid;
use CodeIgniter\Database\BaseConnection;

/**
 * Orkestrasi payroll: muat parameter ber-versi, validasi pra-proses, hitung slip seluruh karyawan,
 * alur periode (DRAFT → REVIEW → OWNER_APPROVED → FINAL → PAID + reopen oleh Owner), serta export CSV.
 */
class PayrollService
{
    public function __construct(
        private readonly BaseConnection $db,
        private readonly LeaveBalanceService $balances,
        private readonly Settings $settings,
        private readonly FieldCrypto $crypto,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * Muat seluruh parameter regulasi yang berlaku pada tanggal `onDate` (effective_from <= onDate).
     *
     * @return array<string, mixed>
     */
    public function loadRegulationParams(string $onDate): array
    {
        // BPJS per program (effective_from terbaru)
        $bpjsRows = $this->db->query(
            'SELECT b.* FROM bpjs_rates b
             INNER JOIN (
                 SELECT program, MAX(effective_from) AS eff
                 FROM bpjs_rates
                 WHERE effective_from <= ? AND (effective_to IS NULL OR effective_to >= ?)
                 GROUP BY program
             ) latest ON latest.program = b.program AND latest.eff = b.effective_from',
            [$onDate, $onDate],
        )->getResultArray();
        $bpjsRates = [];
        foreach ($bpjsRows as $r) {
            $bpjsRates[$r['program']] = $r;
        }

        // PTKP per status
        $ptkpRows = $this->db->query(
            'SELECT p.* FROM pph21_ptkp p
             INNER JOIN (
                 SELECT status, MAX(effective_from) AS eff
                 FROM pph21_ptkp WHERE effective_from <= ? GROUP BY status
             ) latest ON latest.status = p.status AND latest.eff = p.effective_from',
            [$onDate],
        )->getResultArray();
        $ptkp = [];
        foreach ($ptkpRows as $r) {
            $ptkp[$r['status']] = $r;
        }

        // TER per kategori (effective_from terbaru)
        $terRates = ['A' => [], 'B' => [], 'C' => []];
        foreach (['A', 'B', 'C'] as $cat) {
            $effRow = $this->db->table('pph21_ter_rates')
                ->selectMax('effective_from', 'eff')
                ->where('category', $cat)
                ->where('effective_from <=', $onDate)
                ->get()->getRowArray();

            if (! empty($effRow['eff'])) {
                $terRates[$cat] = $this->db->table('pph21_ter_rates')
                    ->where('category', $cat)
                    ->where('effective_from', $effRow['eff'])
                    ->orderBy('gross_from', 'ASC')
                    ->get()->getResultArray();
            }
        }

        // Pasal 17 brackets
        $brEffRow = $this->db->table('pph21_brackets')
            ->selectMax('effective_from', 'eff')
            ->where('effective_from <=', $onDate)
            ->get()->getRowArray();

        $brackets = [];
        if (! empty($brEffRow['eff'])) {
            $brackets = $this->db->table('pph21_brackets')
                ->where('effective_from', $brEffRow['eff'])
                ->orderBy('lower_bound', 'ASC')
                ->get()->getResultArray();
        }

        $optSetting = function (string $key, mixed $default) use ($onDate): mixed {
            try {
                return $this->settings->get($key, $onDate);
            } catch (\RuntimeException) {
                return $default;
            }
        };

        return [
            'bpjs_rates'                    => $bpjsRates,
            'ptkp'                          => $ptkp,
            'ter_rates'                     => $terRates,
            'pph21_brackets'                => $brackets,
            'overtime_divisor'              => $this->settings->int('overtime_divisor', $onDate),
            'overtime_mode'                 => (string) $optSetting('overtime_mode', 'PP35_FORMULA'),
            'overtime_flat_rate_workday'    => (string) $optSetting('overtime_flat_rate_workday', '0'),
            'overtime_flat_rate_holiday'    => (string) $optSetting('overtime_flat_rate_holiday', '0'),
            'overtime_mult_workday_first'   => (string) $optSetting('overtime_mult_workday_first', '1.5'),
            'overtime_mult_workday_next'    => (string) $optSetting('overtime_mult_workday_next', '2'),
            'overtime_mult_holiday_1_8'     => (string) $optSetting('overtime_mult_holiday_1_8', '2'),
            'overtime_mult_holiday_9'       => (string) $optSetting('overtime_mult_holiday_9', '3'),
            'overtime_mult_holiday_10_plus' => (string) $optSetting('overtime_mult_holiday_10_plus', '4'),
            'overtime_max_hours_per_day'    => (float) $optSetting('overtime_max_hours_per_day', 12),
            'non_npwp_surcharge'            => (string) $this->settings->get('non_npwp_surcharge', $onDate),
            'biaya_jabatan_pct'             => (string) $this->settings->get('biaya_jabatan_pct', $onDate),
            'biaya_jabatan_max_year'        => (string) $this->settings->get('biaya_jabatan_max_year', $onDate),
            'payroll_rounding_unit'         => $this->settings->int('payroll_rounding_unit', $onDate),
            'absent_deduction_enabled'      => (bool) $this->settings->get('absent_deduction_enabled', $onDate),
            'late_deduction_enabled'        => (bool) $optSetting('late_deduction_enabled', false),
            'late_deduction_amount'         => (string) $optSetting('late_deduction_amount', '0'),
            'permit_deduction_enabled'      => (bool) $optSetting('permit_deduction_enabled', false),
            'default_tax_method'            => (string) $this->settings->get('default_tax_method', $onDate),
            'fixed_work_days_per_month'     => (int) $optSetting('fixed_work_days_per_month', 0),
        ];
    }

    /**
     * Buat periode payroll baru (status DRAFT).
     *
     * @return array{ok: bool, id?: string, error?: string}
     */
    public function createPeriod(CurrentUser $actor, int $year, int $month, string $cutoffStart, string $cutoffEnd): array
    {
        if ($month < 1 || $month > 12 || $year < 2020 || $year > 2100) {
            return ['ok' => false, 'error' => 'Tahun atau bulan periode tidak valid.'];
        }
        if ($cutoffEnd < $cutoffStart) {
            return ['ok' => false, 'error' => 'Tanggal akhir cut-off harus sama dengan atau setelah tanggal mulai.'];
        }

        $exists = $this->db->table('payroll_periods')->where('year', $year)->where('month', $month)->countAllResults() > 0;
        if ($exists) {
            return ['ok' => false, 'error' => sprintf('Periode payroll %04d-%02d sudah ada.', $year, $month)];
        }

        $id  = Uuid::v4();
        $row = [
            'id'           => $id,
            'year'         => $year,
            'month'        => $month,
            'cutoff_start' => $cutoffStart,
            'cutoff_end'   => $cutoffEnd,
            'status'       => 'DRAFT',
        ];

        $this->db->table('payroll_periods')->insert($row);
        $this->audit->log($actor->id, 'payroll.period.create', 'payroll_periods', $id, null, $row);

        return ['ok' => true, 'id' => $id];
    }

    /**
     * Checklist validasi sebelum memproses payroll (implementation-plan.md §4C).
     *
     * @return list<array{level: 'warning'|'info', message: string}>
     */
    public function preRunChecklist(array $period): array
    {
        $items = [];

        $pendingAtt = $this->db->table('attendances')
            ->where('status', 'PENDING_REVIEW')
            ->where('work_date >=', $period['cutoff_start'])
            ->where('work_date <=', $period['cutoff_end'])
            ->countAllResults();
        if ($pendingAtt > 0) {
            $items[] = ['level' => 'warning', 'message' => "{$pendingAtt} absensi pada periode ini masih berstatus Perlu Review."];
        }

        $pendingReq = $this->db->table('requests')
            ->where('status', 'PENDING')
            ->where('start_date <=', $period['cutoff_end'])
            ->where('end_date >=', $period['cutoff_start'])
            ->countAllResults();
        if ($pendingReq > 0) {
            $items[] = ['level' => 'warning', 'message' => "{$pendingReq} pengajuan cuti/izin/lembur pada periode ini masih menunggu persetujuan."];
        }

        $noNpwp = $this->db->table('employees')
            ->where('deleted_at IS NULL', null, false)
            ->where('is_active', 1)
            ->groupStart()->where('npwp IS NULL', null, false)->orWhere('npwp', '')->groupEnd()
            ->countAllResults();
        if ($noNpwp > 0) {
            $items[] = ['level' => 'info', 'message' => "{$noNpwp} karyawan aktif belum memiliki NPWP (surcharge +20% berlaku saat true-up Desember)."];
        }

        $noSalary = $this->db->query(
            'SELECT COUNT(*) AS cnt FROM employees e
             WHERE e.deleted_at IS NULL AND e.is_active = 1
               AND NOT EXISTS (
                   SELECT 1 FROM employee_salary es
                   WHERE es.employee_id = e.id AND es.effective_from <= ?
                     AND (es.effective_to IS NULL OR es.effective_to >= ?)
               )',
            [$period['cutoff_end'], $period['cutoff_start']],
        )->getRowArray();

        if ((int) ($noSalary['cnt'] ?? 0) > 0) {
            $items[] = ['level' => 'warning', 'message' => "{$noSalary['cnt']} karyawan aktif belum memiliki komponen gaji."];
        }

        return $items;
    }

    /**
     * Hitung / hitung ulang seluruh slip gaji untuk satu periode (hanya jika status DRAFT atau REVIEW).
     *
     * @param array{mode?: string, manual_amount?: string} $thrOptions
     *
     * @return array{ok: bool, processed?: int, error?: string}
     */
    public function processPeriod(CurrentUser $actor, string $periodId, array $thrOptions = []): array
    {
        $period = $this->db->table('payroll_periods')->where('id', $periodId)->get()->getRowArray();
        if ($period === null) {
            return ['ok' => false, 'error' => 'Periode payroll tidak ditemukan.'];
        }

        if (! in_array($period['status'], ['DRAFT', 'REVIEW'], true)) {
            return ['ok' => false, 'error' => 'Periode sudah disetujui/final dan terkunci. Tidak dapat dihitung ulang.'];
        }

        $params        = $this->loadRegulationParams((string) $period['cutoff_end']);
        $calendarDays  = max(1, (int) $this->balances->countWorkingDays((string) $period['cutoff_start'], (string) $period['cutoff_end']));
        $fixedDays     = (int) ($params['fixed_work_days_per_month'] ?? 0);
        $totalWorkDays = $fixedDays > 0 ? $fixedDays : $calendarDays;

        $employees = $this->db->table('employees')
            ->where('deleted_at IS NULL', null, false)
            ->where('join_date <=', $period['cutoff_end'])
            ->groupStart()
                ->where('resign_date IS NULL', null, false)
                ->orWhere('resign_date >=', $period['cutoff_start'])
            ->groupEnd()
            ->orderBy('employee_no', 'ASC')
            ->get()->getResultArray();

        $this->db->transStart();
        $processed = 0;

        foreach ($employees as $emp) {
            $components = $this->activeSalaryComponents($emp['id'], (string) $period['cutoff_end']);
            if ($components === []) {
                continue;
            }

            // Hari kerja aktif (prorata jika masuk/keluar di tengah periode)
            $effStart   = max((string) $period['cutoff_start'], (string) $emp['join_date']);
            $effEnd     = ! empty($emp['resign_date'])
                ? min((string) $period['cutoff_end'], (string) $emp['resign_date'])
                : (string) $period['cutoff_end'];
            $isFullPeriod = ($effStart === (string) $period['cutoff_start'] && $effEnd === (string) $period['cutoff_end']);
            $activeDays   = $isFullPeriod
                ? $totalWorkDays
                : min($totalWorkDays, (int) $this->balances->countWorkingDays($effStart, $effEnd));

            // Kehadiran valid pada periode
            $attRows = $this->db->table('attendances')
                ->select('work_date, late_minutes')
                ->where('employee_id', $emp['id'])
                ->where('type', 'CHECK_IN')
                ->where('work_date >=', $effStart)
                ->where('work_date <=', $effEnd)
                ->whereIn('status', ['VALID', 'OFFLINE_SYNCED', 'MANUAL_CORRECTION'])
                ->get()->getResultArray();

            $presentDays = count($attRows);
            $lateCount   = count(array_filter($attRows, static fn ($a) => (int) $a['late_minutes'] > 0));

            // Cuti berbayar, izin & cuti tak berbayar yang APPROVED pada periode
            $approvedLeaves = $this->db->table('requests r')
                ->select('r.kind, r.total_days, lt.is_paid')
                ->join('leave_types lt', 'lt.id = r.leave_type_id', 'left')
                ->where('r.employee_id', $emp['id'])
                ->whereIn('r.kind', ['LEAVE', 'PERMIT', 'SICK'])
                ->where('r.status', 'APPROVED')
                ->where('r.start_date <=', $effEnd)
                ->where('r.end_date >=', $effStart)
                ->get()->getResultArray();

            $paidLeaveDays   = 0.0;
            $unpaidLeaveDays = 0.0;
            $permitDays      = 0.0;
            foreach ($approvedLeaves as $lv) {
                $d = (float) ($lv['total_days'] ?? 0);
                if ($lv['kind'] === 'PERMIT') {
                    $permitDays += $d;
                }
                if ((bool) ($lv['is_paid'] ?? true)) {
                    $paidLeaveDays += $d;
                } else {
                    $unpaidLeaveDays += $d;
                }
            }

            // Jika belum ada absensi sama sekali di periode (mis. simulasi awal), jangan langsung anggap alpa penuh kecuali ada cuti tanpa gaji.
            $absentDays = $presentDays > 0
                ? max(0, $activeDays - $presentDays - (int) round($paidLeaveDays))
                : (int) round($unpaidLeaveDays);

            // Lembur approved
            $overtimes = $this->db->table('overtime_records')
                ->where('employee_id', $emp['id'])
                ->where('work_date >=', $effStart)
                ->where('work_date <=', $effEnd)
                ->get()->getResultArray();

            $isResignMonth = ! empty($emp['resign_date'])
                && (string) $emp['resign_date'] >= (string) $period['cutoff_start']
                && (string) $emp['resign_date'] <= (string) $period['cutoff_end'];
            $isTrueUp      = ((int) $period['month'] === 12) || $isResignMonth;

            // Agregasi YTD (Jan..bulan sebelum periode ini di tahun yang sama) untuk true-up Desember/resign
            $ytd = ['gross' => '0.00', 'jht_jp' => '0.00', 'pph21' => '0.00'];
            if ($isTrueUp) {
                $ytdRow = $this->db->query(
                    'SELECT COALESCE(SUM(ps.gross_income), 0) AS gross,
                            COALESCE(SUM(ps.jht_employee + ps.jp_employee), 0) AS jht_jp,
                            COALESCE(SUM(ps.pph21), 0) AS pph21
                     FROM payslips ps
                     JOIN payroll_periods pp ON pp.id = ps.period_id
                     WHERE ps.employee_id = ? AND pp.year = ? AND pp.month < ?',
                    [$emp['id'], (int) $period['year'], (int) $period['month']],
                )->getRowArray();
                if ($ytdRow !== null) {
                    $ytd = [
                        'gross'  => (string) $ytdRow['gross'],
                        'jht_jp' => (string) $ytdRow['jht_jp'],
                        'pph21'  => (string) $ytdRow['pph21'],
                    ];
                }
            }

            // Hitung masa kerja (bulan) hingga akhir periode untuk opsi THR prorata (< 12 bulan)
            $joinDt        = new \DateTimeImmutable((string) $emp['join_date']);
            $endDt         = new \DateTimeImmutable((string) $period['cutoff_end']);
            $diff          = $joinDt->diff($endDt);
            $serviceMonths = $diff->invert ? 0 : (($diff->y * 12) + $diff->m);

            $calc = PayrollEngine::calculatePayslip([
                'work_days'             => $totalWorkDays,
                'active_work_days'      => $activeDays,
                'present_days'          => $presentDays > 0 ? $presentDays : $activeDays,
                'absent_days'           => $absentDays,
                'late_count'            => $lateCount,
                'permit_days'           => $permitDays,
                'leave_days'            => $paidLeaveDays + $unpaidLeaveDays,
                'components'            => $components,
                'overtime_records'      => $overtimes,
                'thr'                   => [
                    'mode'           => strtoupper((string) ($thrOptions['mode'] ?? 'NONE')),
                    'manual_amount'  => (string) ($thrOptions['manual_amount'] ?? '0'),
                    'service_months' => $serviceMonths,
                ],
                'jkk_risk_class'        => (string) $emp['jkk_risk_class'],
                'ptkp_status'           => (string) $emp['ptkp_status'],
                'tax_method'            => (string) $emp['tax_method'],
                'npwp'                  => $emp['npwp'],
                'is_december_or_resign' => $isTrueUp,
                'ytd_gross_before'      => $ytd['gross'],
                'ytd_jht_jp_before'     => $ytd['jht_jp'],
                'ytd_pph21_before'      => $ytd['pph21'],
            ], $params);

            $existing = $this->db->table('payslips')
                ->select('id')
                ->where('period_id', $periodId)
                ->where('employee_id', $emp['id'])
                ->get()->getRowArray();

            $slipId = $existing['id'] ?? Uuid::v4();
            $slipRow = [
                'period_id'         => $periodId,
                'employee_id'       => $emp['id'],
                'work_days'         => $calc['work_days'],
                'present_days'      => $calc['present_days'],
                'absent_days'       => $calc['absent_days'],
                'late_count'        => $calc['late_count'],
                'leave_days'        => $calc['leave_days'],
                'gross_income'      => $calc['gross_income'],
                'total_earnings'    => $calc['total_earnings'],
                'total_deductions'  => $calc['total_deductions'],
                'bpjs_kes_employee' => $calc['bpjs_kes_employee'],
                'bpjs_kes_employer' => $calc['bpjs_kes_employer'],
                'jht_employee'      => $calc['jht_employee'],
                'jht_employer'      => $calc['jht_employer'],
                'jp_employee'       => $calc['jp_employee'],
                'jp_employer'       => $calc['jp_employer'],
                'jkk_employer'      => $calc['jkk_employer'],
                'jkm_employer'      => $calc['jkm_employer'],
                'pph21'             => $calc['pph21'],
                'pph21_method'      => $calc['pph21_method'],
                'net_pay'           => $calc['net_pay'],
                'calc_snapshot'     => json_encode($calc['calc_snapshot'], JSON_THROW_ON_ERROR),
                'status'            => $period['status'],
            ];

            if ($existing !== null) {
                $this->db->table('payslips')->where('id', $slipId)->update($slipRow);
                $this->db->table('payslip_items')->where('payslip_id', $slipId)->delete();
            } else {
                $this->db->table('payslips')->insert(['id' => $slipId] + $slipRow);
            }

            foreach ($calc['items'] as $it) {
                $this->db->table('payslip_items')->insert([
                    'id'             => Uuid::v4(),
                    'payslip_id'     => $slipId,
                    'component_code' => $it['component_code'],
                    'label'          => $it['label'],
                    'type'           => $it['type'],
                    'amount'         => $it['amount'],
                    'note'           => $it['note'],
                ]);
            }

            $processed++;
        }

        $this->audit->log($actor->id, 'payroll.process', 'payroll_periods', $periodId, null, ['processed' => $processed]);
        $this->db->transComplete();

        return $this->db->transStatus()
            ? ['ok' => true, 'processed' => $processed]
            : ['ok' => false, 'error' => 'Gagal memproses payroll periode ini.'];
    }

    /**
     * Transisi status periode: DRAFT → REVIEW → OWNER_APPROVED → FINAL → PAID,
     * serta REOPEN (FINAL → REVIEW, khusus Owner dengan alasan wajib + audit).
     *
     * @return array{ok: bool, error?: string}
     */
    public function transitionPeriod(CurrentUser $actor, string $periodId, string $targetStatus, ?string $reason = null): array
    {
        $targetStatus = strtoupper(trim($targetStatus));
        $allowedMap   = [
            'DRAFT'          => ['REVIEW'],
            'REVIEW'         => ['OWNER_APPROVED', 'DRAFT'],
            'OWNER_APPROVED' => ['FINAL', 'REVIEW'],
            'FINAL'          => ['PAID', 'REVIEW'],
            'PAID'           => [],
        ];

        $this->db->transStart();
        $period = $this->db->query('SELECT * FROM payroll_periods WHERE id = ? FOR UPDATE', [$periodId])->getRowArray();
        if ($period === null) {
            $this->db->transRollback();

            return ['ok' => false, 'error' => 'Periode payroll tidak ditemukan.'];
        }

        $from = $period['status'];
        if (! in_array($targetStatus, $allowedMap[$from] ?? [], true)) {
            $this->db->transRollback();

            return ['ok' => false, 'error' => "Transisi status dari {$from} ke {$targetStatus} tidak diperbolehkan."];
        }

        // Hanya Owner (payroll:finalize) yang boleh approve/finalize/reopen periode.
        if (in_array($targetStatus, ['OWNER_APPROVED', 'FINAL'], true) || ($from === 'FINAL' && $targetStatus === 'REVIEW')) {
            if (! $actor->can('payroll:finalize')) {
                $this->db->transRollback();

                return ['ok' => false, 'error' => 'Hanya Owner yang berwenang menyetujui, memfinalisasi, atau membuka ulang periode payroll.'];
            }
        }

        if ($from === 'FINAL' && $targetStatus === 'REVIEW' && trim((string) $reason) === '') {
            $this->db->transRollback();

            return ['ok' => false, 'error' => 'Alasan wajib diisi saat membuka ulang periode yang sudah Final.'];
        }

        $update = ['status' => $targetStatus];
        if ($targetStatus === 'FINAL') {
            $update['finalized_by'] = $actor->id;
            $update['finalized_at'] = Clock::nowDb();
        }

        $this->db->table('payroll_periods')->where('id', $periodId)->update($update);
        $this->db->table('payslips')->where('period_id', $periodId)->update(['status' => $targetStatus]);

        $this->audit->log($actor->id, 'payroll.status.' . strtolower($targetStatus), 'payroll_periods', $periodId, ['status' => $from], [
            'status' => $targetStatus,
            'reason' => $reason,
        ]);
        $this->db->transComplete();

        return $this->db->transStatus()
            ? ['ok' => true]
            : ['ok' => false, 'error' => 'Gagal mengubah status periode.'];
    }

    /**
     * Simpan/perbarui komponen gaji karyawan (riwayat ber-versi).
     * Aturan database.md §4: Admin tidak boleh mengubah gaji miliknya sendiri.
     *
     * @param array<string, string> $amountsByComponentId
     *
     * @return array{ok: bool, error?: string}
     */
    public function saveEmployeeSalary(CurrentUser $actor, string $employeeId, array $amountsByComponentId, string $effectiveFrom): array
    {
        if ($actor->roleCode === 'ADMIN' && $actor->employeeId === $employeeId) {
            return ['ok' => false, 'error' => 'Admin tidak diperbolehkan mengubah gaji miliknya sendiri.'];
        }

        $this->db->transStart();
        foreach ($amountsByComponentId as $compId => $rawAmount) {
            $clean = preg_replace('/[^\d.]/', '', (string) $rawAmount);
            if ($clean === '' || ! is_numeric($clean)) {
                continue;
            }
            $amount = number_format((float) $clean, 2, '.', '');

            // Tutup versi sebelumnya yang masih terbuka
            $this->db->table('employee_salary')
                ->where('employee_id', $employeeId)
                ->where('component_id', $compId)
                ->where('effective_from <', $effectiveFrom)
                ->where('effective_to IS NULL', null, false)
                ->update(['effective_to' => date('Y-m-d', strtotime($effectiveFrom . ' -1 day'))]);

            $sameDay = $this->db->table('employee_salary')
                ->where('employee_id', $employeeId)
                ->where('component_id', $compId)
                ->where('effective_from', $effectiveFrom)
                ->get()->getRowArray();

            if ($sameDay !== null) {
                $this->db->table('employee_salary')->where('id', $sameDay['id'])->update(['amount' => $amount]);
            } elseif ((float) $amount > 0) {
                $this->db->table('employee_salary')->insert([
                    'id'             => Uuid::v4(),
                    'employee_id'    => $employeeId,
                    'component_id'   => $compId,
                    'amount'         => $amount,
                    'effective_from' => $effectiveFrom,
                ]);
            }
        }

        $this->audit->log($actor->id, 'salary.update', 'employee_salary', $employeeId, null, [
            'effective_from' => $effectiveFrom,
            'count'          => count($amountsByComponentId),
        ]);
        $this->db->transComplete();

        return ['ok' => $this->db->transStatus()];
    }

    /**
     * Export CSV transfer bank (mendekripsi nomor rekening hanya saat export oleh peran berwenang).
     */
    public function exportBankTransferCsv(CurrentUser $actor, string $periodId): string
    {
        $rows = $this->db->table('payslips ps')
            ->select('e.employee_no, e.full_name, e.bank_name, e.bank_account_no_enc, e.bank_account_name, ps.net_pay')
            ->join('employees e', 'e.id = ps.employee_id')
            ->where('ps.period_id', $periodId)
            ->orderBy('e.employee_no', 'ASC')
            ->get()->getResultArray();

        $this->audit->log($actor->id, 'payroll.export.bank', 'payroll_periods', $periodId, null, ['rows' => count($rows)]);

        $fp = fopen('php://temp', 'rb+');
        fputcsv($fp, ['employee_no', 'full_name', 'bank_name', 'bank_account_no', 'bank_account_name', 'net_pay']);
        foreach ($rows as $r) {
            fputcsv($fp, [
                $r['employee_no'],
                $r['full_name'],
                $r['bank_name'] ?? '',
                $this->crypto->decrypt($r['bank_account_no_enc']) ?? '',
                $r['bank_account_name'] ?? $r['full_name'],
                $r['net_pay'],
            ]);
        }
        rewind($fp);
        $csv = (string) stream_get_contents($fp);
        fclose($fp);

        return $csv;
    }

    /**
     * Export CSV rekap payroll + BPJS + PPh 21.
     */
    public function exportRecapCsv(CurrentUser $actor, string $periodId): string
    {
        $rows = $this->db->table('payslips ps')
            ->select('e.employee_no, e.full_name, e.npwp, e.ptkp_status, ps.*')
            ->join('employees e', 'e.id = ps.employee_id')
            ->where('ps.period_id', $periodId)
            ->orderBy('e.employee_no', 'ASC')
            ->get()->getResultArray();

        $this->audit->log($actor->id, 'payroll.export.recap', 'payroll_periods', $periodId, null, ['rows' => count($rows)]);

        $fp = fopen('php://temp', 'rb+');
        fputcsv($fp, [
            'employee_no', 'full_name', 'npwp', 'ptkp', 'total_earnings', 'gross_pph',
            'bpjs_kes_emp', 'bpjs_kes_er', 'jht_emp', 'jht_er', 'jp_emp', 'jp_er', 'jkk_er', 'jkm_er',
            'pph21', 'pph21_method', 'total_deductions', 'net_pay',
        ]);
        foreach ($rows as $r) {
            fputcsv($fp, [
                $r['employee_no'], $r['full_name'], $r['npwp'] ?? '', $r['ptkp_status'],
                $r['total_earnings'], $r['gross_income'],
                $r['bpjs_kes_employee'], $r['bpjs_kes_employer'],
                $r['jht_employee'], $r['jht_employer'],
                $r['jp_employee'], $r['jp_employer'],
                $r['jkk_employer'], $r['jkm_employer'],
                $r['pph21'], $r['pph21_method'], $r['total_deductions'], $r['net_pay'],
            ]);
        }
        rewind($fp);
        $csv = (string) stream_get_contents($fp);
        fclose($fp);

        return $csv;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function activeSalaryComponents(string $employeeId, string $onDate): array
    {
        return $this->db->query(
            'SELECT sc.code, sc.name, sc.type, sc.is_fixed, sc.is_taxable, sc.is_bpjs_base, sc.calc_method, es.amount
             FROM employee_salary es
             JOIN salary_components sc ON sc.id = es.component_id
             INNER JOIN (
                 SELECT component_id, MAX(effective_from) AS eff
                 FROM employee_salary
                 WHERE employee_id = ? AND effective_from <= ?
                   AND (effective_to IS NULL OR effective_to >= ?)
                 GROUP BY component_id
             ) latest ON latest.component_id = es.component_id AND latest.eff = es.effective_from
             WHERE es.employee_id = ?
             ORDER BY sc.type ASC, sc.code ASC',
            [$employeeId, $onDate, $onDate, $employeeId],
        )->getResultArray();
    }
}
