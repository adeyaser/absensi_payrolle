<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Clock;
use App\Services\FaceService;
use App\Services\LocationService;
use DateTimeZone;

class DashboardController extends BaseController
{
    public function index(): string
    {
        $user  = $this->currentUser();
        $db    = db_connect();
        $acl   = service('acl');
        $today = Clock::now()->setTimezone(new DateTimeZone($this->displayTimezone()))->format('Y-m-d');

        // Status absen pribadi hari ini
        $myToday = [];
        if ($user->employeeId !== null) {
            $rows = $db->table('attendances')
                ->where('employee_id', $user->employeeId)
                ->where('work_date', $today)
                ->orderBy('captured_at', 'ASC')
                ->get()->getResultArray();
            foreach ($rows as $r) {
                $myToday[$r['type']] = $r;
            }
        }

        $faceService = new FaceService($db, service('fieldCrypto'), service('settings'), service('audit'));
        $hasFace     = $user->employeeId !== null ? $faceService->hasActiveTemplate($user->employeeId) : false;

        $assignedLocations = $user->employeeId !== null
            ? (new LocationService($db, service('audit')))->activeForEmployee($user->employeeId, $today)
            : [];

        // Ringkasan sesuai scope ACL (SELF / TEAM / ALL)
        $visibleIds = $acl->visibleEmployeeIds($user, 'attendance_history:view');
        $presentToday = 0;
        $lateToday    = 0;

        if ($visibleIds === null || $visibleIds !== []) {
            $b = $db->table('attendances')
                ->where('work_date', $today)
                ->where('type', 'CHECK_IN')
                ->whereIn('status', ['VALID', 'OFFLINE_SYNCED', 'MANUAL_CORRECTION', 'PENDING_REVIEW']);
            if ($visibleIds !== null) {
                $b->whereIn('employee_id', $visibleIds);
            }
            $presentToday = $b->countAllResults();

            $bLate = $db->table('attendances')
                ->where('work_date', $today)
                ->where('type', 'CHECK_IN')
                ->where('late_minutes >', 0);
            if ($visibleIds !== null) {
                $bLate->whereIn('employee_id', $visibleIds);
            }
            $lateToday = $bLate->countAllResults();
        }

        // Antrean verifikasi (hanya untuk peran dengan attendance_review:view)
        $pendingReview = 0;
        if ($user->can('attendance_review:view')) {
            $revIds = $acl->visibleEmployeeIds($user, 'attendance_review:view');
            if ($revIds === null || $revIds !== []) {
                $bRev = $db->table('attendances')->where('status', 'PENDING_REVIEW');
                if ($revIds !== null) {
                    $bRev->whereIn('employee_id', $revIds);
                }
                $pendingReview = $bRev->countAllResults();
            }
        }

        $activeLocations = $user->can('location:view')
            ? $db->table('attendance_locations')->where('is_active', 1)->where('deleted_at IS NULL', null, false)->countAllResults()
            : count($assignedLocations);

        return $this->render('dashboard/index', [
            'pageTitle'         => 'Beranda',
            'activeMenu'        => 'dashboard',
            'today'             => $today,
            'myToday'           => $myToday,
            'hasFace'           => $hasFace,
            'assignedLocations' => $assignedLocations,
            'kpi'               => [
                'scope'           => $user->scope('dashboard:view'),
                'presentToday'    => $presentToday,
                'lateToday'       => $lateToday,
                'pendingReview'   => $pendingReview,
                'activeLocations' => $activeLocations,
            ],
        ]);
    }
}
