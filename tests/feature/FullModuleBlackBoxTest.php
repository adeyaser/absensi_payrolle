<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Seeds\DemoSeeder;
use App\Libraries\AuditLogger;
use App\Libraries\Auth\Acl;
use App\Libraries\FieldCrypto;
use App\Services\EmployeeService;
use App\Services\LocationService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Pengujian Black-Box lintas seluruh modul (HTTP routes, matriks ACL 4 role,
 * validasi batas parameter lokasi/karyawan/master/payroll simulator).
 */
final class FullModuleBlackBoxTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    public function testRoleAccessMatrixAcrossAllModules(): void
    {
        $ids = [
            'STAFF'   => $this->userId('staf'),
            'MANAGER' => $this->userId('atasan'),
            'ADMIN'   => $this->userId('admin'),
            'OWNER'   => $this->userId('owner.demo'),
        ];

        // [path => [ROLE => expectedStatus]]
        $matrix = [
            '/dashboard'            => ['STAFF' => 200, 'MANAGER' => 200, 'ADMIN' => 200, 'OWNER' => 200],
            '/attendance'           => ['STAFF' => 200, 'MANAGER' => 200, 'ADMIN' => 200, 'OWNER' => 200],
            '/attendance/history'   => ['STAFF' => 200, 'MANAGER' => 200, 'ADMIN' => 200, 'OWNER' => 200],
            '/attendance/review'    => ['STAFF' => 403, 'MANAGER' => 200, 'ADMIN' => 200, 'OWNER' => 200],
            '/locations'            => ['STAFF' => 403, 'MANAGER' => 200, 'ADMIN' => 200, 'OWNER' => 200],
            '/locations/new'        => ['STAFF' => 403, 'MANAGER' => 403, 'ADMIN' => 200, 'OWNER' => 403],
            '/employees'            => ['STAFF' => 200, 'MANAGER' => 200, 'ADMIN' => 200, 'OWNER' => 200],
            '/employees/new'        => ['STAFF' => 403, 'MANAGER' => 403, 'ADMIN' => 200, 'OWNER' => 403],
            '/requests'             => ['STAFF' => 200, 'MANAGER' => 200, 'ADMIN' => 200, 'OWNER' => 200],
            '/requests/new'         => ['STAFF' => 200, 'MANAGER' => 200, 'ADMIN' => 200, 'OWNER' => 200],
            '/approvals'            => ['STAFF' => 403, 'MANAGER' => 200, 'ADMIN' => 200, 'OWNER' => 200],
            '/approvals/calendar'   => ['STAFF' => 403, 'MANAGER' => 200, 'ADMIN' => 200, 'OWNER' => 200],
            '/payroll'              => ['STAFF' => 403, 'MANAGER' => 403, 'ADMIN' => 200, 'OWNER' => 200],
            '/payroll/salaries'     => ['STAFF' => 403, 'MANAGER' => 403, 'ADMIN' => 200, 'OWNER' => 200],
            '/payroll/regulations'  => ['STAFF' => 403, 'MANAGER' => 403, 'ADMIN' => 200, 'OWNER' => 200],
            '/payroll/simulator'    => ['STAFF' => 403, 'MANAGER' => 403, 'ADMIN' => 200, 'OWNER' => 200],
            '/payslips'             => ['STAFF' => 200, 'MANAGER' => 200, 'ADMIN' => 200, 'OWNER' => 200],
            '/masters'              => ['STAFF' => 403, 'MANAGER' => 403, 'ADMIN' => 200, 'OWNER' => 200],
            '/settings'             => ['STAFF' => 403, 'MANAGER' => 403, 'ADMIN' => 200, 'OWNER' => 200],
            '/devices'              => ['STAFF' => 403, 'MANAGER' => 403, 'ADMIN' => 200, 'OWNER' => 200],
            '/audit'                => ['STAFF' => 403, 'MANAGER' => 403, 'ADMIN' => 200, 'OWNER' => 200],
            '/notifications'        => ['STAFF' => 200, 'MANAGER' => 200, 'ADMIN' => 200, 'OWNER' => 200],
        ];

        foreach ($matrix as $path => $expectations) {
            foreach ($expectations as $role => $expectedStatus) {
                $res    = $this->withSession(['user_id' => $ids[$role]])->get($path);
                $actual = $res->response()->getStatusCode();
                $this->assertSame(
                    $expectedStatus,
                    $actual,
                    "Role {$role} mengakses {$path} seharusnya {$expectedStatus}, mendapat {$actual}.",
                );
            }
        }
    }

    public function testLocationParameterBoundariesAndSoftDelete(): void
    {
        $admin = (new Acl($this->db))->loadUser($this->userId('admin'));
        $svc   = new LocationService($this->db, new AuditLogger($this->db));

        // Radius di bawah minimum (19 m) & di atas maksimum (501 m) ditolak
        $tooSmall = $svc->create($admin, ['name' => 'Test Kecil', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 19, 'assign_mode' => 'ALL', 'is_active' => 1]);
        $this->assertFalse($tooSmall['ok']);

        $tooBig = $svc->create($admin, ['name' => 'Test Besar', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 501, 'assign_mode' => 'ALL', 'is_active' => 1]);
        $this->assertFalse($tooBig['ok']);

        // Tanggal berlaku terbalik ditolak
        $badDates = $svc->create($admin, ['name' => 'Test Tanggal', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100, 'valid_from' => '2026-12-31', 'valid_until' => '2026-01-01', 'assign_mode' => 'ALL', 'is_active' => 1]);
        $this->assertFalse($badDates['ok']);

        // Batas valid (20 m) berhasil lalu soft delete menjaga baris di DB
        $ok = $svc->create($admin, ['name' => 'Titik Batas 20m', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 20, 'assign_mode' => 'ALL', 'is_active' => 1]);
        $this->assertTrue($ok['ok']);

        $del = $svc->delete($admin, $ok['id']);
        $this->assertTrue($del['ok']);
        $this->assertNull($svc->find($ok['id']));

        $raw = $this->db->table('attendance_locations')->where('id', $ok['id'])->get()->getRowArray();
        $this->assertNotNull($raw['deleted_at']);

        // Cleanup data uji
        $this->db->table('attendance_locations')->where('id', $ok['id'])->delete();
    }

    public function testEmployeeAntiCircularHierarchyAndSensitiveFieldMasking(): void
    {
        $acl     = new Acl($this->db);
        $admin   = $acl->loadUser($this->userId('admin'));
        $manager = $acl->loadUser($this->userId('atasan'));
        $staff   = $acl->loadUser($this->userId('staf'));

        $svc = new EmployeeService($this->db, $acl, new FieldCrypto(service('encrypter')), new AuditLogger($this->db));

        // Hierarki melingkar: Atasan tidak boleh diatur agar atasannya adalah bawahannya sendiri (staf)
        $circular = $svc->update($admin, $manager->employeeId, [
            'employee_no' => 'EMP-0003',
            'full_name'   => 'Budi Santoso',
            'join_date'   => '2025-01-06',
            'manager_id'  => $staff->employeeId,
        ]);
        $this->assertFalse($circular['ok']);

        // Staf melihat detail dirinya: kolom sensitif (NPWP/bank) dibatasi (can_see_sensitive = false)
        $selfView = $svc->findFor($staff, $staff->employeeId);
        $this->assertNotNull($selfView);
        $this->assertFalse($selfView['can_see_sensitive']);
        $this->assertNull($selfView['bank_account_no_masked']);

        // Admin melihat detail karyawan: can_see_sensitive = true
        $adminView = $svc->findFor($admin, $staff->employeeId);
        $this->assertNotNull($adminView);
        $this->assertTrue($adminView['can_see_sensitive']);
    }

    public function testMasterTabsAndSimulatorRenderProperly(): void
    {
        $adminId = $this->userId('admin');

        foreach (['departments', 'positions', 'holidays', 'leave_types'] as $tab) {
            $res = $this->withSession(['user_id' => $adminId])->get('/masters?tab=' . $tab);
            $res->assertOK();
        }

        $sim = $this->withSession(['user_id' => $adminId])->get('/payroll/simulator');
        $sim->assertOK();
        $sim->assertSee('Take Home Pay');
    }

    private function userId(string $username): string
    {
        $row = $this->db->table('users')->select('id')->where('username', $username)->get()->getRowArray();
        $this->assertNotNull($row);

        return $row['id'];
    }
}
