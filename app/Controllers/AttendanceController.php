<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Clock;
use App\Services\AttendanceService;
use App\Services\DeviceService;
use App\Services\FaceService;
use App\Services\LocationService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use DateTimeZone;

class AttendanceController extends BaseController
{
    private function attendanceService(): AttendanceService
    {
        $db    = db_connect();
        $audit = service('audit');

        return new AttendanceService(
            $db,
            new LocationService($db, $audit),
            new FaceService($db, service('fieldCrypto'), service('settings'), $audit),
            new DeviceService($db, $audit),
            service('settings'),
            $audit,
            $this->displayTimezone(),
        );
    }

    /** Halaman Absen 3 langkah (lokasi → kamera + liveness → kirim). */
    public function checkPage(): string
    {
        $user  = $this->currentUser();
        $db    = db_connect();
        $today = Clock::now()->setTimezone(new DateTimeZone($this->displayTimezone()))->format('Y-m-d');

        $todayRecords = [];
        if ($user->employeeId !== null) {
            $rows = $db->table('attendances')
                ->where('employee_id', $user->employeeId)
                ->where('work_date', $today)
                ->whereIn('status', ['VALID', 'OFFLINE_SYNCED', 'MANUAL_CORRECTION', 'PENDING_REVIEW'])
                ->get()->getResultArray();
            foreach ($rows as $r) {
                $todayRecords[$r['type']] = $r;
            }
        }

        $faceSvc = new FaceService($db, service('fieldCrypto'), service('settings'), service('audit'));
        $hasFace = $user->employeeId !== null ? $faceSvc->hasActiveTemplate($user->employeeId) : false;

        return $this->render('attendance/check', [
            'pageTitle'    => 'Absen',
            'activeMenu'   => 'attendance',
            'today'        => $today,
            'todayRecords' => $todayRecords,
            'hasFace'      => $hasFace,
            'maxAccuracy'  => service('settings')->float('max_gps_accuracy_m'),
        ]);
    }

    /** Pratinjau jarak GPS ke titik terdekat (POST /api/attendance/preview). */
    public function previewApi(): ResponseInterface
    {
        $user = $this->currentUser();
        if ($user->employeeId === null) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'message' => 'Akun belum terhubung dengan data karyawan.']);
        }

        $body = $this->request->getJSON(true);
        if (! is_array($body)) {
            return $this->response->setStatusCode(400)->setJSON(['ok' => false, 'message' => 'Format permintaan harus JSON.']);
        }

        $lat = filter_var($body['lat'] ?? null, FILTER_VALIDATE_FLOAT);
        $lng = filter_var($body['lng'] ?? null, FILTER_VALIDATE_FLOAT);
        $acc = filter_var($body['accuracy'] ?? null, FILTER_VALIDATE_FLOAT);

        if ($lat === false || $lng === false || $acc === false) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'message' => 'Koordinat tidak valid.']);
        }

        return $this->response->setJSON(
            $this->attendanceService()->previewGeofence($user->employeeId, (float) $lat, (float) $lng, (float) $acc),
        );
    }

    /** Endpoint absensi utama (POST /api/attendance/check). */
    public function checkApi(): ResponseInterface
    {
        $body = $this->request->getJSON(true);
        if (! is_array($body)) {
            return $this->response->setStatusCode(400)->setJSON(['ok' => false, 'code' => 'BAD_REQUEST', 'message' => 'Format permintaan harus JSON.']);
        }

        $result = $this->attendanceService()->check($this->currentUser(), $body);

        return $this->response->setStatusCode($result['status_code'])->setJSON($result);
    }

    /** Riwayat absensi tersaring scope ACL (SELF / TEAM / ALL). */
    public function history(): string
    {
        $user       = $this->currentUser();
        $visibleIds = service('acl')->visibleEmployeeIds($user, 'attendance_history:view');
        $dateFrom   = trim((string) $this->request->getGet('from')) ?: date('Y-m-01');
        $dateTo     = trim((string) $this->request->getGet('to')) ?: date('Y-m-d');
        $status     = trim((string) $this->request->getGet('status'));

        $records = [];
        if ($visibleIds === null || $visibleIds !== []) {
            $b = db_connect()->table('attendances a')
                ->select('a.*, e.employee_no, e.full_name, l.name AS location_name')
                ->join('employees e', 'e.id = a.employee_id')
                ->join('attendance_locations l', 'l.id = a.location_id', 'left')
                ->where('a.work_date >=', $dateFrom)
                ->where('a.work_date <=', $dateTo)
                ->orderBy('a.captured_at', 'DESC')
                ->limit(200);

            if ($visibleIds !== null) {
                $b->whereIn('a.employee_id', $visibleIds);
            }
            if ($status !== '') {
                $b->where('a.status', $status);
            }
            $records = $b->get()->getResultArray();
        }

        return $this->render('attendance/history', [
            'pageTitle'  => 'Riwayat Absensi',
            'activeMenu' => 'history',
            'records'    => $records,
            'filters'    => ['from' => $dateFrom, 'to' => $dateTo, 'status' => $status],
        ]);
    }

    /** Antrean verifikasi absensi (PENDING_REVIEW) untuk Atasan / Admin / Owner. */
    public function reviewQueue(): string
    {
        $user       = $this->currentUser();
        $visibleIds = service('acl')->visibleEmployeeIds($user, 'attendance_review:view');

        $items = [];
        if ($visibleIds === null || $visibleIds !== []) {
            $b = db_connect()->table('attendances a')
                ->select('a.*, e.employee_no, e.full_name, l.name AS location_name')
                ->join('employees e', 'e.id = a.employee_id')
                ->join('attendance_locations l', 'l.id = a.location_id', 'left')
                ->where('a.status', 'PENDING_REVIEW')
                ->orderBy('a.captured_at', 'ASC');

            if ($visibleIds !== null) {
                $b->whereIn('a.employee_id', $visibleIds);
            }
            $items = $b->get()->getResultArray();
        }

        return $this->render('attendance/review', [
            'pageTitle'  => 'Verifikasi Absensi',
            'activeMenu' => 'review',
            'items'      => $items,
            'canApprove' => $user->can('attendance_review:approve'),
        ]);
    }

    /** Setujui / Tolak absensi PENDING_REVIEW (larangan approve milik sendiri). */
    public function decideReview(string $id): RedirectResponse
    {
        $user     = $this->currentUser();
        $decision = strtoupper(trim((string) $this->request->getPost('decision')));
        $note     = trim((string) $this->request->getPost('review_note'));

        if (! in_array($decision, ['APPROVE', 'REJECT'], true)) {
            return redirect()->back()->with('error', 'Keputusan tidak valid.');
        }

        $db  = db_connect();
        $att = $db->table('attendances')->where('id', $id)->get()->getRowArray();

        if ($att === null || $att['status'] !== 'PENDING_REVIEW') {
            return redirect()->back()->with('error', 'Data absensi tidak ditemukan atau sudah diverifikasi.');
        }

        if ($user->employeeId !== null && $att['employee_id'] === $user->employeeId) {
            return redirect()->back()->with('error', 'Anda tidak boleh memverifikasi absensi milik Anda sendiri.');
        }

        $approvable = service('acl')->approvableEmployeeIds($user, 'attendance_review:approve');
        if ($approvable !== null && ! in_array($att['employee_id'], $approvable, true)) {
            return redirect()->back()->with('error', 'Karyawan ini berada di luar lingkup tim Anda.');
        }

        $newStatus = $decision === 'APPROVE' ? 'VALID' : 'REJECTED';
        $now       = Clock::nowDb();

        $db->table('attendances')->where('id', $id)->update([
            'status'      => $newStatus,
            'reviewed_by' => $user->id,
            'reviewed_at' => $now,
            'review_note' => $note !== '' ? mb_substr($note, 0, 500) : null,
        ]);

        service('audit')->log($user->id, 'attendance.review.' . strtolower($decision), 'attendances', $id, ['status' => 'PENDING_REVIEW'], [
            'status'      => $newStatus,
            'review_note' => $note,
        ]);

        return redirect()->to('/attendance/review')->with('success', $decision === 'APPROVE' ? 'Absensi disetujui.' : 'Absensi ditolak.');
    }

    /**
     * Sajikan foto bukti absensi dari direktori privat dengan pengecekan ACL (anti-IDOR).
     */
    public function photo(string $id): ResponseInterface
    {
        $user = $this->currentUser();
        $att  = db_connect()->table('attendances')->select('employee_id, photo_url')->where('id', $id)->get()->getRowArray();

        if ($att === null || empty($att['photo_url'])) {
            return $this->response->setStatusCode(404)->setBody('Foto tidak ditemukan.');
        }

        $allowed = service('acl')->canAccessEmployee($user, 'attendance_history:view', $att['employee_id'])
            || service('acl')->canAccessEmployee($user, 'attendance_review:view', $att['employee_id']);

        if (! $allowed) {
            return $this->response->setStatusCode(403)->setBody('Akses ditolak.');
        }

        $absPath = realpath(WRITEPATH . 'uploads/' . $att['photo_url']);
        $baseDir = realpath(WRITEPATH . 'uploads/attendance');

        if ($absPath === false || $baseDir === false || ! str_starts_with($absPath, $baseDir) || ! is_file($absPath)) {
            return $this->response->setStatusCode(404)->setBody('File foto tidak ditemukan.');
        }

        $mime = mime_content_type($absPath) ?: 'image/jpeg';

        return $this->response
            ->setHeader('Content-Type', $mime)
            ->setHeader('Cache-Control', 'private, max-age=300')
            ->setBody((string) file_get_contents($absPath));
    }
}
