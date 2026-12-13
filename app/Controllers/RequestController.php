<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\DelegationService;
use App\Services\LeaveBalanceService;
use App\Services\NotificationService;
use App\Services\RequestService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

class RequestController extends BaseController
{
    private const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
    private const MAX_FILE_MB  = 3;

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

    public function index(): string
    {
        $user = $this->currentUser();
        $db   = db_connect();

        $requests = [];
        $balances = [];

        if ($user->employeeId !== null) {
            $requests = $db->table('requests r')
                ->select('r.*, lt.name AS leave_type_name')
                ->join('leave_types lt', 'lt.id = r.leave_type_id', 'left')
                ->where('r.employee_id', $user->employeeId)
                ->orderBy('r.created_at', 'DESC')
                ->limit(100)
                ->get()->getResultArray();

            $balances = $db->table('leave_balances lb')
                ->select('lb.*, lt.name AS leave_type_name, lt.code')
                ->join('leave_types lt', 'lt.id = lb.leave_type_id')
                ->where('lb.employee_id', $user->employeeId)
                ->where('lb.year', (int) date('Y'))
                ->get()->getResultArray();
        }

        return $this->render('requests/index', [
            'pageTitle'  => 'Pengajuan Saya',
            'activeMenu' => 'requests',
            'requests'   => $requests,
            'balances'   => $balances,
        ]);
    }

    public function createForm(): string
    {
        $db = db_connect();

        return $this->render('requests/form', [
            'pageTitle'  => 'Buat Pengajuan',
            'activeMenu' => 'requests',
            'requestRow' => null,
            'leaveTypes' => $db->table('leave_types')->orderBy('name', 'ASC')->get()->getResultArray(),
            'routeSteps' => $this->requestService()->previewRoute($this->currentUser()),
        ]);
    }

    public function store(): RedirectResponse
    {
        $attachment = $this->handleUpload();
        if ($attachment['error'] !== null) {
            return redirect()->back()->withInput()->with('error', $attachment['error']);
        }

        $res = $this->requestService()->create($this->currentUser(), $this->request->getPost(), $attachment['path']);
        if (! $res['ok']) {
            return redirect()->back()->withInput()->with('error', $res['error']);
        }

        $msg = match ($res['status'] ?? '') {
            'APPROVED' => 'Pengajuan otomatis disetujui.',
            'DRAFT'    => 'Pengajuan disimpan sebagai draft.',
            default    => 'Pengajuan berhasil dikirim ke jalur persetujuan.',
        };

        return redirect()->to('/requests/' . $res['id'])->with('success', $msg);
    }

    public function show(string $id): string|RedirectResponse
    {
        $user = $this->currentUser();
        $db   = db_connect();

        $req = $db->table('requests r')
            ->select('r.*, e.full_name AS employee_name, e.employee_no, lt.name AS leave_type_name')
            ->join('employees e', 'e.id = r.employee_id')
            ->join('leave_types lt', 'lt.id = r.leave_type_id', 'left')
            ->where('r.id', $id)
            ->get()->getRowArray();

        if ($req === null) {
            return redirect()->to('/requests')->with('error', 'Pengajuan tidak ditemukan.');
        }

        $isOwnerOfReq = $user->employeeId !== null && $req['employee_id'] === $user->employeeId;
        $canViewOther = $user->can('approval:view') && service('acl')->canAccessEmployee($user, 'approval:view', $req['employee_id']);

        if (! $isOwnerOfReq && ! $canViewOther) {
            return redirect()->to('/requests')->with('error', 'Anda tidak memiliki akses untuk melihat pengajuan ini.');
        }

        $steps = $db->table('approval_steps s')
            ->select('s.*, ea.full_name AS approver_name, ed.full_name AS delegated_from_name')
            ->join('employees ea', 'ea.id = s.approver_id', 'left')
            ->join('employees ed', 'ed.id = s.delegated_from', 'left')
            ->where('s.request_id', $id)
            ->orderBy('s.step_no', 'ASC')
            ->get()->getResultArray();

        $activeStep = null;
        foreach ($steps as $s) {
            if ((int) $s['step_no'] === (int) $req['current_step'] && $s['decision'] === 'WAITING') {
                $activeStep = $s;
                break;
            }
        }

        $canDecide = $req['status'] === 'PENDING'
            && ! $isOwnerOfReq
            && $user->can('approval:approve')
            && $activeStep !== null
            && $user->employeeId !== null
            && $activeStep['approver_id'] === $user->employeeId;

        return $this->render('requests/show', [
            'pageTitle'  => 'Pengajuan ' . $req['request_no'],
            'activeMenu' => $isOwnerOfReq ? 'requests' : 'approvals',
            'req'        => $req,
            'steps'      => $steps,
            'isMine'     => $isOwnerOfReq,
            'canDecide'  => $canDecide,
            'leaveTypes' => $db->table('leave_types')->orderBy('name', 'ASC')->get()->getResultArray(),
        ]);
    }

    public function resubmit(string $id): RedirectResponse
    {
        $attachment = $this->handleUpload();
        if ($attachment['error'] !== null) {
            return redirect()->back()->withInput()->with('error', $attachment['error']);
        }

        $res = $this->requestService()->resubmit($this->currentUser(), $id, $this->request->getPost(), $attachment['path']);
        if (! $res['ok']) {
            return redirect()->back()->withInput()->with('error', $res['error']);
        }

        return redirect()->to('/requests/' . $id)->with('success', 'Pengajuan berhasil diajukan ulang.');
    }

    public function cancel(string $id): RedirectResponse
    {
        $res = $this->requestService()->cancel($this->currentUser(), $id);
        if (! $res['ok']) {
            return redirect()->back()->with('error', $res['error']);
        }

        return redirect()->to('/requests/' . $id)->with('success', 'Pengajuan dibatalkan.');
    }

    /** Unduh lampiran privat dengan cek ACL (anti-IDOR). */
    public function attachment(string $id): ResponseInterface
    {
        $user = $this->currentUser();
        $req  = db_connect()->table('requests')->select('employee_id, attachment_url')->where('id', $id)->get()->getRowArray();

        if ($req === null || empty($req['attachment_url'])) {
            return $this->response->setStatusCode(404)->setBody('Lampiran tidak ditemukan.');
        }

        $allowed = ($user->employeeId !== null && $req['employee_id'] === $user->employeeId)
            || ($user->can('approval:view') && service('acl')->canAccessEmployee($user, 'approval:view', $req['employee_id']));

        if (! $allowed) {
            return $this->response->setStatusCode(403)->setBody('Akses ditolak.');
        }

        $absPath = realpath(WRITEPATH . 'uploads/' . $req['attachment_url']);
        $baseDir = realpath(WRITEPATH . 'uploads/requests');

        if ($absPath === false || $baseDir === false || ! str_starts_with($absPath, $baseDir) || ! is_file($absPath)) {
            return $this->response->setStatusCode(404)->setBody('File lampiran tidak ditemukan.');
        }

        return $this->response
            ->setHeader('Content-Type', mime_content_type($absPath) ?: 'application/octet-stream')
            ->setHeader('Content-Disposition', 'inline; filename="' . basename($absPath) . '"')
            ->setBody((string) file_get_contents($absPath));
    }

    /**
     * @return array{path: ?string, error: ?string}
     */
    private function handleUpload(): array
    {
        $file = $this->request->getFile('attachment');
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return ['path' => null, 'error' => null];
        }

        if (! $file->isValid()) {
            return ['path' => null, 'error' => 'File lampiran gagal diunggah.'];
        }

        if ($file->getSizeByUnit('mb') > self::MAX_FILE_MB) {
            return ['path' => null, 'error' => 'Ukuran lampiran maksimal 3 MB.'];
        }

        $mime = $file->getMimeType();
        if (! in_array($mime, self::ALLOWED_MIME, true)) {
            return ['path' => null, 'error' => 'Format lampiran harus JPG, PNG, WebP, atau PDF.'];
        }

        $subDir = 'requests/' . date('Y-m');
        $absDir = WRITEPATH . 'uploads/' . $subDir;
        if (! is_dir($absDir) && ! mkdir($absDir, 0750, true) && ! is_dir($absDir)) {
            return ['path' => null, 'error' => 'Gagal menyiapkan folder lampiran.'];
        }

        $newName = $file->getRandomName();
        $file->move($absDir, $newName);

        return ['path' => $subDir . '/' . $newName, 'error' => null];
    }
}
