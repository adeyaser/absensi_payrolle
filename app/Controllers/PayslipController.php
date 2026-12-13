<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\HTTP\RedirectResponse;

class PayslipController extends BaseController
{
    public function index(): string
    {
        $user  = $this->currentUser();
        $scope = $user->scope('payslip:view');
        $db    = db_connect();

        $b = $db->table('payslips ps')
            ->select('ps.*, pp.year, pp.month, pp.status AS period_status, e.employee_no, e.full_name')
            ->join('payroll_periods pp', 'pp.id = ps.period_id')
            ->join('employees e', 'e.id = ps.employee_id')
            ->orderBy('pp.year', 'DESC')
            ->orderBy('pp.month', 'DESC')
            ->limit(100);

        if ($scope !== 'ALL') {
            if ($user->employeeId === null) {
                $slips = [];
            } else {
                // Staf/Atasan hanya melihat slip sendiri yang sudah FINAL/PAID.
                $slips = $b->where('ps.employee_id', $user->employeeId)
                    ->whereIn('pp.status', ['FINAL', 'PAID'])
                    ->get()->getResultArray();
            }
        } else {
            $slips = $b->get()->getResultArray();
        }

        return $this->render('payslips/index', [
            'pageTitle'  => 'Slip Gaji',
            'activeMenu' => 'payslips',
            'slips'      => $slips,
            'isAllScope' => $scope === 'ALL',
        ]);
    }

    public function show(string $id): string|RedirectResponse
    {
        $data = $this->loadAuthorizedSlip($id);
        if ($data === null) {
            return redirect()->to('/payslips')->with('error', 'Slip gaji tidak ditemukan atau di luar hak akses Anda.');
        }

        return $this->render('payslips/show', array_merge($data, [
            'pageTitle'  => sprintf('Slip Gaji %04d-%02d', $data['slip']['year'], $data['slip']['month']),
            'activeMenu' => 'payslips',
        ]));
    }

    public function printView(string $id): string|RedirectResponse
    {
        $data = $this->loadAuthorizedSlip($id);
        if ($data === null) {
            return redirect()->to('/payslips')->with('error', 'Slip gaji tidak ditemukan atau di luar hak akses Anda.');
        }

        $db         = db_connect();
        $payrollSvc = new \App\Services\PayrollService(
            $db,
            new \App\Services\LeaveBalanceService($db, service('settings')),
            service('settings'),
            service('fieldCrypto'),
            service('audit'),
        );
        $regParams  = $payrollSvc->loadRegulationParams((string) $data['slip']['cutoff_end']);

        return view('payslips/print', $data + [
            'branding'  => $this->branding(),
            'bpjsRates' => $regParams['bpjs_rates'],
        ]);
    }

    /**
     * @return array{slip: array<string, mixed>, items: list<array<string, mixed>>, snapshot: array<string, mixed>}|null
     */
    private function loadAuthorizedSlip(string $id): ?array
    {
        $user  = $this->currentUser();
        $scope = $user->scope('payslip:view');
        $db    = db_connect();

        $slip = $db->table('payslips ps')
            ->select('ps.*, pp.year, pp.month, pp.cutoff_start, pp.cutoff_end, pp.status AS period_status, e.employee_no, e.full_name, e.ptkp_status, e.npwp, e.tax_method, e.jkk_risk_class, e.bank_name, e.bank_account_no_enc, e.bank_account_name, d.name AS department_name, p.name AS position_name')
            ->join('payroll_periods pp', 'pp.id = ps.period_id')
            ->join('employees e', 'e.id = ps.employee_id')
            ->join('departments d', 'd.id = e.department_id', 'left')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->where('ps.id', $id)
            ->get()->getRowArray();

        if ($slip === null) {
            return null;
        }

        $slip['bank_account_no'] = service('fieldCrypto')->decrypt($slip['bank_account_no_enc']);
        unset($slip['bank_account_no_enc']);

        if ($scope !== 'ALL') {
            if ($user->employeeId === null || $slip['employee_id'] !== $user->employeeId) {
                return null;
            }
            if (! in_array($slip['period_status'], ['FINAL', 'PAID'], true)) {
                return null;
            }
        }

        $items = $db->table('payslip_items')
            ->where('payslip_id', $id)
            ->orderBy("FIELD(type, 'EARNING', 'DEDUCTION', 'EMPLOYER_COST')", '', false)
            ->get()->getResultArray();

        return [
            'slip'     => $slip,
            'items'    => $items,
            'snapshot' => json_decode((string) $slip['calc_snapshot'], true) ?: [],
        ];
    }
}
