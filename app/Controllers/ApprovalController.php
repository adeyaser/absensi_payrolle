<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\DelegationService;
use App\Services\LeaveBalanceService;
use App\Services\NotificationService;
use App\Services\RequestService;
use CodeIgniter\HTTP\RedirectResponse;

class ApprovalController extends BaseController
{
    private function requestService(): RequestService
    {
        $db    = db_connect();
        $audit = service('audit');

        return new RequestService(
            $db,
            new LeaveBalanceService($db, service('settings')),
            new DelegationService($db, $audit),
            new NotificationService($db),
            $audit,
            $this->displayTimezone(),
        );
    }

    /** Daftar persetujuan: tab "Menunggu Saya" + seluruh pengajuan sesuai scope ACL. */
    public function index(): string
    {
        $user = $this->currentUser();
        $db   = db_connect();
        $tab  = (string) ($this->request->getGet('tab') ?: ($user->can('approval:approve') ? 'mine' : 'all'));

        $waitingForMe = [];
        if ($user->can('approval:approve') && $user->employeeId !== null) {
            $waitingForMe = $db->table('approval_steps s')
                ->select('r.*, e.full_name AS employee_name, e.employee_no, lt.name AS leave_type_name, s.step_no, s.step_role, s.delegated_from')
                ->join('requests r', 'r.id = s.request_id')
                ->join('employees e', 'e.id = r.employee_id')
                ->join('leave_types lt', 'lt.id = r.leave_type_id', 'left')
                ->where('r.status', 'PENDING')
                ->where('s.decision', 'WAITING')
                ->where('s.step_no = r.current_step', null, false)
                ->where('s.approver_id', $user->employeeId)
                ->where('r.employee_id !=', $user->employeeId)
                ->orderBy('r.created_at', 'ASC')
                ->get()->getResultArray();
        }

        $visibleIds = service('acl')->visibleEmployeeIds($user, 'approval:view');
        $allItems   = [];
        if ($visibleIds === null || $visibleIds !== []) {
            $b = $db->table('requests r')
                ->select('r.*, e.full_name AS employee_name, e.employee_no, lt.name AS leave_type_name')
                ->join('employees e', 'e.id = r.employee_id')
                ->join('leave_types lt', 'lt.id = r.leave_type_id', 'left')
                ->orderBy('r.created_at', 'DESC')
                ->limit(100);
            if ($visibleIds !== null) {
                $b->whereIn('r.employee_id', $visibleIds);
            }
            $allItems = $b->get()->getResultArray();
        }

        return $this->render('approvals/index', [
            'pageTitle'    => 'Persetujuan',
            'activeMenu'   => 'approvals',
            'tab'          => $tab,
            'waitingForMe' => $waitingForMe,
            'allItems'     => $allItems,
            'canApprove'   => $user->can('approval:approve'),
        ]);
    }

    public function decide(string $id): RedirectResponse
    {
        $decision = (string) $this->request->getPost('decision');
        $note     = (string) $this->request->getPost('note');

        $res = $this->requestService()->decide($this->currentUser(), $id, $decision, $note);
        if (! $res['ok']) {
            return redirect()->back()->with('error', $res['error']);
        }

        $msg = match (strtoupper($decision)) {
            'APPROVE'  => 'Pengajuan disetujui.',
            'REJECT'   => 'Pengajuan ditolak.',
            'REVISION' => 'Permintaan revisi dikirim ke pengaju.',
            default    => 'Keputusan disimpan.',
        };

        return redirect()->to('/approvals')->with('success', $msg);
    }

    /** Kalender cuti/izin tim (bulan berjalan) — implementation-plan.md Fase 3. */
    public function calendar(): string
    {
        $user  = $this->currentUser();
        $month = trim((string) $this->request->getGet('month'));
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = date('Y-m');
        }

        $start      = $month . '-01';
        $end        = date('Y-m-t', strtotime($start));
        $visibleIds = service('acl')->visibleEmployeeIds($user, 'approval:view');

        $events = [];
        if ($visibleIds === null || $visibleIds !== []) {
            $b = db_connect()->table('requests r')
                ->select('r.id, r.request_no, r.kind, r.start_date, r.end_date, r.total_days, r.status, e.full_name, e.employee_no, lt.name AS leave_type_name')
                ->join('employees e', 'e.id = r.employee_id')
                ->join('leave_types lt', 'lt.id = r.leave_type_id', 'left')
                ->whereIn('r.kind', ['LEAVE', 'PERMIT', 'SICK'])
                ->whereIn('r.status', ['APPROVED', 'PENDING'])
                ->where('r.start_date <=', $end)
                ->where('r.end_date >=', $start)
                ->orderBy('r.start_date', 'ASC');
            if ($visibleIds !== null) {
                $b->whereIn('r.employee_id', $visibleIds);
            }
            $events = $b->get()->getResultArray();
        }

        return $this->render('approvals/calendar', [
            'pageTitle'  => 'Kalender Cuti Tim',
            'activeMenu' => 'approvals',
            'month'      => $month,
            'events'     => $events,
        ]);
    }

    /** Manajemen delegasi persetujuan sementara. */
    public function delegations(): string
    {
        $user = $this->currentUser();
        $db   = db_connect();
        $svc  = new DelegationService($db, service('audit'));

        $isAll = $user->scope('approval:view') === 'ALL';
        $list  = $svc->listFor($isAll ? null : $user->employeeId);

        $candidates = $db->table('employees')
            ->select('id, employee_no, full_name')
            ->where('deleted_at IS NULL', null, false)
            ->where('is_active', 1)
            ->orderBy('full_name', 'ASC')
            ->get()->getResultArray();

        return $this->render('approvals/delegations', [
            'pageTitle'   => 'Delegasi Persetujuan',
            'activeMenu'  => 'approvals',
            'delegations' => $list,
            'candidates'  => $candidates,
        ]);
    }

    public function storeDelegation(): RedirectResponse
    {
        $user = $this->currentUser();
        if ($user->employeeId === null) {
            return redirect()->back()->with('error', 'Akun tidak terhubung dengan data karyawan.');
        }

        $res = (new DelegationService(db_connect(), service('audit')))->create(
            $user->id,
            $user->employeeId,
            (string) $this->request->getPost('to_employee_id'),
            (string) $this->request->getPost('start_date'),
            (string) $this->request->getPost('end_date'),
        );

        if (! $res['ok']) {
            return redirect()->back()->withInput()->with('error', $res['error']);
        }

        return redirect()->to('/approvals/delegations')->with('success', 'Delegasi persetujuan berhasil disimpan.');
    }

    public function deactivateDelegation(string $id): RedirectResponse
    {
        $user  = $this->currentUser();
        $isAll = $user->scope('approval:view') === 'ALL';
        $ok    = (new DelegationService(db_connect(), service('audit')))->deactivate($user->id, $id, $isAll ? null : $user->employeeId);

        if (! $ok) {
            return redirect()->back()->with('error', 'Delegasi tidak ditemukan atau bukan milik Anda.');
        }

        return redirect()->to('/approvals/delegations')->with('success', 'Delegasi dinonaktifkan.');
    }
}
