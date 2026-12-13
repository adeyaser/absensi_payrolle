<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Database\Seeds\DemoSeeder;
use App\Libraries\AuditLogger;
use App\Libraries\Auth\Acl;
use App\Libraries\Auth\CurrentUser;
use App\Libraries\FieldCrypto;
use App\Libraries\Settings;
use App\Services\LeaveBalanceService;
use App\Services\PayrollService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class PayrollWorkflowTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    private PayrollService $payroll;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $settings      = new Settings($this->db);
        $this->payroll = new PayrollService(
            $this->db,
            new LeaveBalanceService($this->db, $settings),
            $settings,
            new FieldCrypto(service('encrypter')),
            new AuditLogger($this->db),
        );

        $this->db->table('payslip_items')->where('id IS NOT NULL', null, false)->delete();
        $this->db->table('payslips')->where('id IS NOT NULL', null, false)->delete();
        $this->db->table('payroll_periods')->where('id IS NOT NULL', null, false)->delete();
    }

    public function testPeriodLifecycleLockReopenAndAcl(): void
    {
        $admin  = $this->loadUser('admin');
        $owner  = $this->loadUser('owner.demo');
        $atasan = $this->loadUser('atasan');

        // Atasan TIDAK boleh mengakses halaman payroll / gaji bawahan
        $resMgr = $this->withSession(['user_id' => $atasan->id])->get('/payroll');
        $resMgr->assertStatus(403);

        // Admin tidak boleh mengubah gaji miliknya sendiri
        $selfSal = $this->payroll->saveEmployeeSalary($admin, $admin->employeeId, ['x' => '9999999'], '2026-12-01');
        $this->assertFalse($selfSal['ok']);

        // Buat & proses periode
        $created = $this->payroll->createPeriod($admin, 2026, 11, '2026-11-01', '2026-11-30');
        $this->assertTrue($created['ok']);
        $pid = $created['id'];

        $proc = $this->payroll->processPeriod($admin, $pid);
        $this->assertTrue($proc['ok']);
        $this->assertGreaterThanOrEqual(5, $proc['processed']);

        // DRAFT → REVIEW oleh Admin
        $this->assertTrue($this->payroll->transitionPeriod($admin, $pid, 'REVIEW')['ok']);

        // Admin TIDAK boleh approve/finalize
        $adminApprove = $this->payroll->transitionPeriod($admin, $pid, 'OWNER_APPROVED');
        $this->assertFalse($adminApprove['ok']);

        // Owner approve & finalize
        $this->assertTrue($this->payroll->transitionPeriod($owner, $pid, 'OWNER_APPROVED')['ok']);
        $this->assertTrue($this->payroll->transitionPeriod($owner, $pid, 'FINAL')['ok']);

        // Periode FINAL terkunci — tidak bisa dihitung ulang
        $reproc = $this->payroll->processPeriod($admin, $pid);
        $this->assertFalse($reproc['ok']);

        // Reopen oleh Owner butuh alasan wajib
        $reopenNoReason = $this->payroll->transitionPeriod($owner, $pid, 'REVIEW', '');
        $this->assertFalse($reopenNoReason['ok']);

        $reopenOk = $this->payroll->transitionPeriod($owner, $pid, 'REVIEW', 'Koreksi bonus Q4');
        $this->assertTrue($reopenOk['ok']);
    }

    private function loadUser(string $username): CurrentUser
    {
        $row  = $this->db->table('users')->select('id')->where('username', $username)->get()->getRowArray();
        $user = (new Acl($this->db))->loadUser($row['id']);
        $this->assertNotNull($user);

        return $user;
    }
}
