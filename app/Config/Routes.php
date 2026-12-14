<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
$routes->get('/', static fn () => redirect()->to('/dashboard'));

// Auth publik & PWA Manifest + Ikon PNG dinamis (mengambil logo & nama sistem dari Pengaturan)
$routes->get('manifest.json', 'SettingController::manifest');
$routes->get('pwa-icon/(:num).png', 'SettingController::pwaIcon/$1');
$routes->get('login', 'AuthController::loginForm');
$routes->get('captcha', 'AuthController::captcha');
$routes->post('login', 'AuthController::login', ['filter' => 'throttle:10,60']);

// Route terautentikasi
$routes->group('', ['filter' => 'auth'], static function (RouteCollection $routes) {
    $routes->post('logout', 'AuthController::logout');
    $routes->get('password/change', 'AuthController::changePasswordForm');
    $routes->post('password/change', 'AuthController::changePassword', ['filter' => 'throttle:6,60']);

    // Dashboard
    $routes->get('dashboard', 'DashboardController::index', ['filter' => 'permission:dashboard.view']);

    // Absensi
    $routes->get('attendance', 'AttendanceController::checkPage', ['filter' => 'permission:attendance.create']);
    $routes->post('api/attendance/preview', 'AttendanceController::previewApi', ['filter' => 'permission:attendance.create']);
    $routes->post('api/attendance/check', 'AttendanceController::checkApi', ['filter' => ['permission:attendance.create', 'throttle:15,60']]);

    // Riwayat & Verifikasi absensi
    $routes->get('attendance/history', 'AttendanceController::history', ['filter' => 'permission:attendance_history.view']);
    $routes->get('attendance/review', 'AttendanceController::reviewQueue', ['filter' => 'permission:attendance_review.view']);
    $routes->post('attendance/review/(:segment)', 'AttendanceController::decideReview/$1', ['filter' => 'permission:attendance_review.approve']);
    $routes->get('attendance/photo/(:segment)', 'AttendanceController::photo/$1', ['filter' => 'permission:attendance_history.view,attendance_review.view']);

    // Enrollment wajah & liveness challenge
    $routes->get('face/enroll', 'FaceController::enrollForm', ['filter' => 'permission:face.create']);
    $routes->post('api/face/enroll', 'FaceController::enrollApi', ['filter' => 'permission:face.create']);
    $routes->post('face/revoke', 'FaceController::revoke', ['filter' => 'permission:face.create']);
    $routes->get('api/face/challenge', 'FaceController::challengeApi', ['filter' => 'permission:attendance.create']);

    // Titik Absensi dinamis
    $routes->get('locations', 'LocationController::index', ['filter' => 'permission:location.view']);
    $routes->get('locations/new', 'LocationController::createForm', ['filter' => 'permission:location.create']);
    $routes->post('locations', 'LocationController::store', ['filter' => 'permission:location.create']);
    $routes->get('locations/(:segment)/edit', 'LocationController::editForm/$1', ['filter' => 'permission:location.update']);
    $routes->post('locations/(:segment)', 'LocationController::update/$1', ['filter' => 'permission:location.update']);
    $routes->post('locations/(:segment)/delete', 'LocationController::delete/$1', ['filter' => 'permission:location.delete']);

    // Master Karyawan
    $routes->get('employees', 'EmployeeController::index', ['filter' => 'permission:employee.view']);
    $routes->get('employees/new', 'EmployeeController::createForm', ['filter' => 'permission:employee.create']);
    $routes->post('employees', 'EmployeeController::store', ['filter' => 'permission:employee.create']);
    $routes->get('employees/import', 'EmployeeController::importForm', ['filter' => 'permission:employee.create']);
    $routes->post('employees/import', 'EmployeeController::importStore', ['filter' => 'permission:employee.create']);
    $routes->get('employees/(:segment)', 'EmployeeController::show/$1', ['filter' => 'permission:employee.view']);
    $routes->get('employees/(:segment)/edit', 'EmployeeController::editForm/$1', ['filter' => 'permission:employee.update']);
    $routes->post('employees/(:segment)', 'EmployeeController::update/$1', ['filter' => 'permission:employee.update']);
    $routes->post('employees/(:segment)/delete', 'EmployeeController::delete/$1', ['filter' => 'permission:employee.delete']);

    // Cuti, Izin, Lembur, Koreksi Absensi & Approval bertingkat (Fase 3)
    $routes->get('requests', 'RequestController::index', ['filter' => 'permission:request.view']);
    $routes->get('requests/new', 'RequestController::createForm', ['filter' => 'permission:request.create']);
    $routes->post('requests', 'RequestController::store', ['filter' => 'permission:request.create']);
    $routes->get('requests/(:segment)', 'RequestController::show/$1', ['filter' => 'permission:request.view,approval.view']);
    $routes->post('requests/(:segment)/resubmit', 'RequestController::resubmit/$1', ['filter' => 'permission:request.create']);
    $routes->post('requests/(:segment)/cancel', 'RequestController::cancel/$1', ['filter' => 'permission:request.view']);
    $routes->get('requests/(:segment)/attachment', 'RequestController::attachment/$1', ['filter' => 'permission:request.view,approval.view']);

    $routes->get('approvals', 'ApprovalController::index', ['filter' => 'permission:approval.view']);
    $routes->post('approvals/(:segment)/decide', 'ApprovalController::decide/$1', ['filter' => 'permission:approval.approve']);
    $routes->get('approvals/calendar', 'ApprovalController::calendar', ['filter' => 'permission:approval.view']);
    $routes->get('approvals/delegations', 'ApprovalController::delegations', ['filter' => 'permission:approval.approve']);
    $routes->post('approvals/delegations', 'ApprovalController::storeDelegation', ['filter' => 'permission:approval.approve']);
    $routes->post('approvals/delegations/(:segment)/deactivate', 'ApprovalController::deactivateDelegation/$1', ['filter' => 'permission:approval.approve']);

    // Payroll & Slip Gaji (Fase 4)
    $routes->get('payroll', 'PayrollController::index', ['filter' => 'permission:payroll.view']);
    $routes->post('payroll/periods', 'PayrollController::createPeriod', ['filter' => 'permission:payroll.create']);
    $routes->get('payroll/periods/(:segment)', 'PayrollController::showPeriod/$1', ['filter' => 'permission:payroll.view']);
    $routes->post('payroll/periods/(:segment)/process', 'PayrollController::processPeriod/$1', ['filter' => 'permission:payroll.create']);
    $routes->post('payroll/periods/(:segment)/transition', 'PayrollController::transitionPeriod/$1', ['filter' => 'permission:payroll.update,payroll.finalize']);
    $routes->get('payroll/periods/(:segment)/export-recap', 'PayrollController::exportRecap/$1', ['filter' => 'permission:payroll.export']);
    $routes->get('payroll/periods/(:segment)/export-bank', 'PayrollController::exportBank/$1', ['filter' => 'permission:payroll.export']);
    $routes->get('payroll/salaries', 'PayrollController::salaries', ['filter' => 'permission:salary.view']);
    $routes->post('payroll/salaries/components', 'PayrollController::createComponent', ['filter' => 'permission:salary.create']);
    $routes->post('payroll/salaries/components/(:segment)', 'PayrollController::updateComponent/$1', ['filter' => 'permission:salary.update']);
    $routes->post('payroll/salaries/components/(:segment)/delete', 'PayrollController::deleteComponent/$1', ['filter' => 'permission:salary.update']);
    $routes->post('payroll/salaries/(:segment)', 'PayrollController::saveSalary/$1', ['filter' => 'permission:salary.update']);
    $routes->get('payroll/regulations', 'PayrollController::regulations', ['filter' => 'permission:regulation.view']);
    $routes->post('payroll/regulations/ptkp', 'PayrollController::updatePtkp', ['filter' => 'permission:regulation.update']);
    $routes->post('payroll/regulations/bpjs', 'PayrollController::updateBpjs', ['filter' => 'permission:regulation.update']);
    $routes->post('payroll/regulations/settings', 'PayrollController::updatePayrollSettings', ['filter' => 'permission:regulation.update']);
    $routes->post('payroll/regulations/overtime', 'PayrollController::updateOvertimeSettings', ['filter' => 'permission:regulation.update']);
    $routes->post('payroll/regulations/brackets', 'PayrollController::addBracket', ['filter' => 'permission:regulation.update']);
    $routes->match(['GET', 'POST'], 'payroll/simulator', 'PayrollController::simulator', ['filter' => 'permission:payroll.view']);
    $routes->post('payroll/simulator/print', 'PayrollController::simulatorPrint', ['filter' => 'permission:payroll.view']);

    $routes->get('payslips', 'PayslipController::index', ['filter' => 'permission:payslip.view']);
    $routes->get('payslips/(:segment)', 'PayslipController::show/$1', ['filter' => 'permission:payslip.view']);
    $routes->get('payslips/(:segment)/print', 'PayslipController::printView/$1', ['filter' => 'permission:payslip.view']);

    // Notifikasi in-app & polling notifikasi perangkat
    $routes->get('notifications', 'NotificationController::index');
    $routes->post('notifications/read-all', 'NotificationController::markAllRead');
    $routes->get('api/notifications/poll', 'NotificationController::poll');

    // Perangkat, Audit Log & Pengaturan Sistem
    $routes->get('devices', 'DeviceController::index', ['filter' => 'permission:user.view']);
    $routes->post('devices/(:segment)/status', 'DeviceController::updateStatus/$1', ['filter' => 'permission:user.update']);
    $routes->get('audit', 'AuditController::index', ['filter' => 'permission:audit.view']);
    $routes->get('settings', 'SettingController::index', ['filter' => 'permission:setting.view']);
    $routes->post('settings/branding', 'SettingController::updateBranding', ['filter' => 'permission:setting.update']);
    $routes->post('settings/logo/delete', 'SettingController::deleteLogo', ['filter' => 'permission:setting.update']);
    $routes->post('settings/bg-image/delete', 'SettingController::deleteBgImage', ['filter' => 'permission:setting.update']);
    $routes->post('settings/reset', 'SettingController::resetTheme', ['filter' => 'permission:setting.update']);
    $routes->post('settings/attendance', 'SettingController::updateAttendanceSettings', ['filter' => 'permission:setting.update']);
    $routes->post('settings/shifts', 'SettingController::createShift', ['filter' => 'permission:setting.update']);
    $routes->post('settings/shifts/(:segment)', 'SettingController::updateShift/$1', ['filter' => 'permission:setting.update']);
    $routes->post('settings/work-days', 'SettingController::updateWorkDays', ['filter' => 'permission:setting.update']);

    // Master Data (Departemen, Jabatan, Hari Libur, Jenis Cuti/Izin)
    $routes->get('masters', 'MasterController::index', ['filter' => 'permission:setting.view']);
    $routes->post('masters/departments', 'MasterController::storeDepartment', ['filter' => 'permission:setting.update']);
    $routes->post('masters/departments/(:segment)/delete', 'MasterController::deleteDepartment/$1', ['filter' => 'permission:setting.update']);
    $routes->post('masters/positions', 'MasterController::storePosition', ['filter' => 'permission:setting.update']);
    $routes->post('masters/positions/(:segment)/delete', 'MasterController::deletePosition/$1', ['filter' => 'permission:setting.update']);
    $routes->post('masters/holidays', 'MasterController::storeHoliday', ['filter' => 'permission:setting.update']);
    $routes->post('masters/holidays/(:segment)/delete', 'MasterController::deleteHoliday/$1', ['filter' => 'permission:setting.update']);
    $routes->post('masters/leave-types', 'MasterController::storeLeaveType', ['filter' => 'permission:setting.update']);
});
