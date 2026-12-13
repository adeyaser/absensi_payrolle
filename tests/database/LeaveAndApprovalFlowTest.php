<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Database\Seeds\DemoSeeder;
use App\Libraries\AuditLogger;
use App\Libraries\Auth\Acl;
use App\Libraries\Auth\CurrentUser;
use App\Libraries\Clock;
use App\Libraries\Settings;
use App\Services\DelegationService;
use App\Services\LeaveBalanceService;
use App\Services\NotificationService;
use App\Services\RequestService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use DateTimeImmutable;
use DateTimeZone;

final class LeaveAndApprovalFlowTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    private RequestService $requests;
    private LeaveBalanceService $balances;
    private DelegationService $delegations;
    private string $annualTypeId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Clock::freeze(new DateTimeImmutable('2026-12-12 02:00:00', new DateTimeZone('UTC')));

        $settings          = new Settings($this->db);
        $audit             = new AuditLogger($this->db);
        $this->balances    = new LeaveBalanceService($this->db, $settings);
        $this->delegations = new DelegationService($this->db, $audit);
        $this->requests    = new RequestService(
            $this->db,
            $this->balances,
            $this->delegations,
            new NotificationService($this->db),
            $audit,
            'Asia/Jakarta',
        );

        $annual             = $this->db->table('leave_types')->where('code', 'ANNUAL')->get()->getRowArray();
        $this->annualTypeId = $annual['id'];

        // Reset data uji
        $this->db->table('overtime_records')->where('id IS NOT NULL', null, false)->delete();
        $this->db->table('approval_steps')->where('id IS NOT NULL', null, false)->delete();
        $this->db->table('requests')->where('id IS NOT NULL', null, false)->delete();
        $this->db->table('approval_delegations')->where('id IS NOT NULL', null, false)->delete();
        $this->db->table('leave_balances')->update(['used' => 0.0, 'quota' => 12.0, 'carried' => 0.0]);
    }

    protected function tearDown(): void
    {
        Clock::unfreeze();
        parent::tearDown();
    }

    public function testStaffTwoStepApprovalDeductsBalanceOnlyOnFinalApproveAndCancelRestores(): void
    {
        $staf    = $this->loadUser('staf');
        $atasan  = $this->loadUser('atasan');
        $owner   = $this->loadUser('owner.demo');

        // 2026-12-24 (Kam) s.d. 2026-12-28 (Sen): 25 Des libur Natal, 26-27 akhir pekan → 2 hari kerja!
        $created = $this->requests->create($staf, [
            'kind'          => 'LEAVE',
            'leave_type_id' => $this->annualTypeId,
            'start_date'    => '2026-12-24',
            'end_date'      => '2026-12-28',
            'reason'        => 'Cuti akhir tahun',
        ]);
        $this->assertTrue($created['ok']);
        $reqId = $created['id'];

        // Saldo BELUM dipotong saat submit
        $balBefore = $this->balances->getBalance($staf->employeeId, $this->annualTypeId, 2026);
        $this->assertSame(0.0, $balBefore['used']);

        // Self-approval ditolak
        $selfTry = $this->requests->decide($staf, $reqId, 'APPROVE', 'coba sendiri');
        $this->assertFalse($selfTry['ok']);

        // Owner belum bisa approve sebelum giliran tahap 2
        $earlyOwner = $this->requests->decide($owner, $reqId, 'APPROVE');
        $this->assertFalse($earlyOwner['ok']);

        // Tahap 1: Atasan approve → status masih PENDING, saldo belum terpotong
        $step1 = $this->requests->decide($atasan, $reqId, 'APPROVE', 'OK tahap 1');
        $this->assertTrue($step1['ok']);
        $this->assertSame('PENDING', $step1['status']);
        $this->assertSame(0.0, $this->balances->getBalance($staf->employeeId, $this->annualTypeId, 2026)['used']);

        // Tahap 2: Owner approve → APPROVED & saldo terpotong 2.0 hari
        $step2 = $this->requests->decide($owner, $reqId, 'APPROVE', 'Disetujui');
        $this->assertTrue($step2['ok']);
        $this->assertSame('APPROVED', $step2['status']);
        $this->assertSame(2.0, $this->balances->getBalance($staf->employeeId, $this->annualTypeId, 2026)['used']);

        // Pembatalan setelah APPROVED mengembalikan saldo (2.0 → 0.0)
        $cancel = $this->requests->cancel($staf, $reqId);
        $this->assertTrue($cancel['ok']);
        $this->assertSame(0.0, $this->balances->getBalance($staf->employeeId, $this->annualTypeId, 2026)['used']);
    }

    public function testManagerRoutesToOwnerAndOwnerAutoApproves(): void
    {
        $atasan = $this->loadUser('atasan');
        $owner  = $this->loadUser('owner.demo');

        $mgrReq = $this->requests->create($atasan, [
            'kind'          => 'LEAVE',
            'leave_type_id' => $this->annualTypeId,
            'start_date'    => '2026-12-14',
            'end_date'      => '2026-12-14',
            'reason'        => 'Keperluan keluarga',
        ]);
        $this->assertTrue($mgrReq['ok']);
        $this->assertSame('PENDING', $mgrReq['status']);

        $steps = $this->db->table('approval_steps')->where('request_id', $mgrReq['id'])->get()->getResultArray();
        $this->assertCount(1, $steps);
        $this->assertSame('OWNER', $steps[0]['step_role']);

        // Owner auto-approve
        $ownReq = $this->requests->create($owner, [
            'kind'          => 'LEAVE',
            'leave_type_id' => $this->annualTypeId,
            'start_date'    => '2026-12-15',
            'end_date'      => '2026-12-15',
            'reason'        => 'Dinas',
        ]);
        $this->assertTrue($ownReq['ok']);
        $this->assertSame('APPROVED', $ownReq['status']);
    }

    public function testRejectRevisionDelegationOverlapAndInsufficientBalance(): void
    {
        $staf   = $this->loadUser('staf');
        $atasan = $this->loadUser('atasan');
        $admin  = $this->loadUser('admin');
        $owner  = $this->loadUser('owner.demo');

        // Delegasi: Atasan mendelegasikan persetujuan ke Admin
        $del = $this->delegations->create($atasan->id, $atasan->employeeId, $admin->employeeId, '2026-12-10', '2026-12-20');
        $this->assertTrue($del['ok']);

        $req = $this->requests->create($staf, [
            'kind'          => 'LEAVE',
            'leave_type_id' => $this->annualTypeId,
            'start_date'    => '2026-12-16',
            'end_date'      => '2026-12-17',
            'reason'        => 'Urusan pribadi',
        ]);
        $this->assertTrue($req['ok']);

        // Bentrok tanggal ditolak
        $overlap = $this->requests->create($staf, [
            'kind'          => 'LEAVE',
            'leave_type_id' => $this->annualTypeId,
            'start_date'    => '2026-12-17',
            'end_date'      => '2026-12-18',
            'reason'        => 'Bentrok',
        ]);
        $this->assertFalse($overlap['ok']);

        // Admin (sebagai delegasi Atasan) meminta revisi
        $rev = $this->requests->decide($admin, $req['id'], 'REVISION', 'Lengkapi alasan');
        $this->assertTrue($rev['ok']);
        $this->assertSame('NEED_REVISION', $rev['status']);

        // Staf revisi & kirim ulang → Admin (delegasi) menolak
        $resub = $this->requests->resubmit($staf, $req['id'], [
            'kind'          => 'LEAVE',
            'leave_type_id' => $this->annualTypeId,
            'start_date'    => '2026-12-16',
            'end_date'      => '2026-12-17',
            'reason'        => 'Alasan sudah dilengkapi',
        ]);
        $this->assertTrue($resub['ok']);

        $rej = $this->requests->decide($admin, $req['id'], 'REJECT', 'Jadwal padat');
        $this->assertTrue($rej['ok']);
        $this->assertSame('REJECTED', $rej['status']);

        // Saldo kurang ditolak (ajukan 15 hari kerja > kuota 12)
        $tooMany = $this->requests->create($staf, [
            'kind'          => 'LEAVE',
            'leave_type_id' => $this->annualTypeId,
            'start_date'    => '2026-12-01',
            'end_date'      => '2026-12-23',
            'reason'        => 'Melebihi kuota',
        ]);
        $this->assertFalse($tooMany['ok']);
        $this->assertStringContainsString('tidak mencukupi', $tooMany['error']);

        // Overtime approved → masuk overtime_records
        $ot = $this->requests->create($owner, [
            'kind'       => 'OVERTIME',
            'start_date' => '2026-12-14',
            'start_time' => '17:00',
            'end_time'   => '20:00',
            'reason'     => 'Tutup buku',
        ]);
        $this->assertTrue($ot['ok']);
        $otRow = $this->db->table('overtime_records')->where('request_id', $ot['id'])->get()->getRowArray();
        $this->assertNotNull($otRow);
        $this->assertEquals(3.0, (float) $otRow['hours']);
        $this->assertSame('WORKDAY', $otRow['day_type']);
    }

    private function loadUser(string $username): CurrentUser
    {
        $row  = $this->db->table('users')->select('id')->where('username', $username)->get()->getRowArray();
        $user = (new Acl($this->db))->loadUser($row['id']);
        $this->assertNotNull($user);

        return $user;
    }
}
