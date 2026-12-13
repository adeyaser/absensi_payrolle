<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Database\Seeds\DemoSeeder;
use App\Libraries\AuditLogger;
use App\Libraries\Auth\Acl;
use App\Libraries\Clock;
use App\Libraries\FieldCrypto;
use App\Libraries\Settings;
use App\Libraries\Uuid;
use App\Services\AttendanceService;
use App\Services\DeviceService;
use App\Services\FaceService;
use App\Services\LocationService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use DateTimeImmutable;
use DateTimeZone;

final class AttendanceFlowTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    private AttendanceService $attendance;
    private FaceService $face;
    private LocationService $locations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        Clock::freeze(new DateTimeImmutable('2026-12-12 01:05:00', new DateTimeZone('UTC'))); // 08:05 WIB

        $settings         = new Settings($this->db);
        $audit            = new AuditLogger($this->db);
        $crypto           = new FieldCrypto(service('encrypter'));
        $this->locations  = new LocationService($this->db, $audit);
        $this->face       = new FaceService($this->db, $crypto, $settings, $audit);
        $this->attendance = new AttendanceService(
            $this->db,
            $this->locations,
            $this->face,
            new DeviceService($this->db, $audit),
            $settings,
            $audit,
            'Asia/Jakarta',
        );

        // Bersihkan absensi & face_templates milik staf dari run sebelumnya
        $staf = $this->loadUser('staf');
        $this->db->table('attendances')->where('employee_id', $staf->employeeId)->delete();
        $this->db->table('face_templates')->where('employee_id', $staf->employeeId)->delete();
    }

    protected function tearDown(): void
    {
        Clock::unfreeze();
        parent::tearDown();
    }

    public function testCheckInInsideGeofenceWithMatchingFaceAndDuplicateRejected(): void
    {
        $staf = $this->loadUser('staf');
        $vec  = array_fill(0, 128, 0.1);

        $enroll = $this->face->enroll($staf->id, $staf->employeeId, [$vec, $vec, $vec], true, 0.96);
        $this->assertTrue($enroll['ok']);

        $challenge = $this->face->issueLivenessChallenge($staf->id);

        $res = $this->attendance->check($staf, [
            'type'               => 'CHECK_IN',
            'lat'                => -6.175392,
            'lng'                => 106.827153,
            'accuracy'           => 12.0,
            'client_time'        => '2026-12-12T01:05:00Z',
            'descriptor'         => $vec,
            'liveness_token'     => $challenge['token'],
            'liveness_score'     => 0.95,
            'device_fingerprint' => 'fp-staf-primary',
        ]);

        $this->assertTrue($res['ok']);
        $this->assertSame('VALID', $res['code']);
        $this->assertSame(0, $res['attendance']['late_minutes']);

        // Duplikat check-in di hari yang sama ditolak 409
        $dup = $this->attendance->check($staf, [
            'type'               => 'CHECK_IN',
            'lat'                => -6.175392,
            'lng'                => 106.827153,
            'accuracy'           => 12.0,
            'client_time'        => '2026-12-12T01:06:00Z',
            'descriptor'         => $vec,
            'liveness_token'     => $challenge['token'],
            'device_fingerprint' => 'fp-staf-primary',
        ]);

        $this->assertFalse($dup['ok']);
        $this->assertSame(409, $dup['status_code']);
        $this->assertSame('DUPLICATE_ATTENDANCE', $dup['code']);
    }

    public function testThreeFailedFaceAttemptsFallbackToPendingReview(): void
    {
        $staf = $this->loadUser('staf');
        $this->face->enroll($staf->id, $staf->employeeId, [array_fill(0, 128, 0.1)], true);
        $challenge = $this->face->issueLivenessChallenge($staf->id);

        $wrongVec = array_fill(0, 128, 0.9);
        $base     = [
            'type'               => 'CHECK_IN',
            'lat'                => -6.175392,
            'lng'                => 106.827153,
            'accuracy'           => 10.0,
            'client_time'        => '2026-12-12T01:05:00Z',
            'descriptor'         => $wrongVec,
            'liveness_token'     => $challenge['token'],
            'device_fingerprint' => 'fp-staf-primary',
        ];

        $try1 = $this->attendance->check($staf, $base + ['attempt' => 1]);
        $this->assertFalse($try1['ok']);
        $this->assertSame('FACE_MISMATCH', $try1['code']);
        $this->assertSame(2, $try1['attempts_left']);

        $try3 = $this->attendance->check($staf, $base + ['attempt' => 3]);
        $this->assertTrue($try3['ok']);
        $this->assertSame('PENDING_REVIEW', $try3['code']);
        $this->assertStringContainsString('LOW_FACE_SCORE', $try3['attendance']['flags']);
    }

    public function testOfflineQueuedEntersPendingReview(): void
    {
        $staf = $this->loadUser('staf');

        $res = $this->attendance->check($staf, [
            'type'           => 'CHECK_IN',
            'lat'            => -6.175392,
            'lng'            => 106.827153,
            'accuracy'       => 20.0,
            'client_time'    => '2026-12-12T00:55:00Z',
            'offline_queued' => true,
        ]);

        $this->assertTrue($res['ok']);
        $this->assertSame('PENDING_REVIEW', $res['code']);
        $this->assertStringContainsString('OFFLINE_QUEUED', $res['attendance']['flags']);
    }

    public function testExpiredLocationIsNotReturnedAsActive(): void
    {
        $staf  = $this->loadUser('staf');
        $expId = Uuid::v4();

        $this->db->table('attendance_locations')->insert([
            'id'          => $expId,
            'name'        => 'Proyek Lama',
            'latitude'    => -6.200000,
            'longitude'   => 106.800000,
            'radius_m'    => 100,
            'valid_from'  => '2025-01-01',
            'valid_until' => '2025-12-31',
            'assign_mode' => 'ALL',
            'is_active'   => 1,
        ]);

        $activeIds = array_column($this->locations->activeForEmployee($staf->employeeId, '2026-12-12'), 'id');
        $this->assertNotContains($expId, $activeIds);

        $this->db->table('attendance_locations')->where('id', $expId)->delete();
    }

    private function loadUser(string $username): \App\Libraries\Auth\CurrentUser
    {
        $row  = $this->db->table('users')->select('id')->where('username', $username)->get()->getRowArray();
        $user = (new Acl($this->db))->loadUser($row['id']);
        $this->assertNotNull($user);

        return $user;
    }
}
