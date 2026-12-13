<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Database\Seeds\DemoSeeder;
use App\Libraries\Auth\Acl;
use App\Libraries\Uuid;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\AclMatrix;

final class AclMatrixTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    public function testSeededPermissionsMatchAclMatrixExactly(): void
    {
        $rows = $this->db->table('role_permissions rp')
            ->select('r.code AS role_code, p.code AS perm_code, rp.scope')
            ->join('roles r', 'r.id = rp.role_id')
            ->join('permissions p', 'p.id = rp.permission_id')
            ->get()
            ->getResultArray();

        $actual = [];
        foreach ($rows as $r) {
            $actual[$r['perm_code']][$r['role_code']] = $r['scope'];
        }

        $expected = AclMatrix::permissions();
        ksort($actual);
        ksort($expected);

        foreach ($expected as &$grants) {
            ksort($grants);
        }
        foreach ($actual as &$grants) {
            ksort($grants);
        }

        $this->assertSame($expected, $actual);
    }

    public function testRoleAllowAndDenyRules(): void
    {
        $acl = new Acl($this->db);

        $staff   = $acl->loadUser($this->userIdByUsername('staf'));
        $manager = $acl->loadUser($this->userIdByUsername('atasan'));
        $admin   = $acl->loadUser($this->userIdByUsername('admin'));
        $owner   = $acl->loadUser($this->userIdByUsername('owner.demo'));

        $this->assertNotNull($staff);
        $this->assertTrue($staff->can('attendance:create'));
        $this->assertFalse($staff->can('location:create'));
        $this->assertFalse($staff->can('attendance_review:approve'));
        $this->assertFalse($staff->can('payroll:finalize'));

        $this->assertNotNull($manager);
        $this->assertTrue($manager->can('attendance_review:approve'));
        $this->assertSame('TEAM', $manager->scope('employee:view'));
        $this->assertFalse($manager->can('location:create'));
        $this->assertFalse($manager->can('salary:view'));

        $this->assertNotNull($admin);
        $this->assertTrue($admin->can('location:create'));
        $this->assertTrue($admin->can('employee:create'));
        $this->assertFalse($admin->can('payroll:finalize'));

        $this->assertNotNull($owner);
        $this->assertTrue($owner->can('payroll:finalize'));
        $this->assertFalse($owner->can('location:create'));
    }

    public function testManagerTeamScopeIncludesSubordinatesOnly(): void
    {
        $acl     = new Acl($this->db);
        $manager = $acl->loadUser($this->userIdByUsername('atasan'));
        $staff   = $acl->loadUser($this->userIdByUsername('staf'));
        $admin   = $acl->loadUser($this->userIdByUsername('admin'));

        $visible = $acl->visibleEmployeeIds($manager, 'employee:view');
        $this->assertContains($manager->employeeId, $visible);
        $this->assertContains($staff->employeeId, $visible);
        $this->assertNotContains($admin->employeeId, $visible);

        // Recursive CTE: bawahan dari staf juga masuk tim atasan
        $subId = Uuid::v4();
        $this->db->table('employees')->insert([
            'id'          => $subId,
            'employee_no' => 'EMP-SUB-' . random_int(100, 999),
            'full_name'   => 'Bawahan Tingkat 2',
            'manager_id'  => $staff->employeeId,
            'join_date'   => '2026-01-01',
        ]);

        $freshAcl = new Acl($this->db);
        $this->assertContains($subId, $freshAcl->teamEmployeeIds($manager->employeeId));

        $this->db->table('employees')->where('id', $subId)->delete();
    }

    private function userIdByUsername(string $username): string
    {
        $row = $this->db->table('users')->select('id')->where('username', $username)->get()->getRowArray();
        $this->assertNotNull($row);

        return $row['id'];
    }
}
