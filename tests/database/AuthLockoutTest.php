<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Database\Seeds\DemoSeeder;
use App\Libraries\AuditLogger;
use App\Libraries\Clock;
use App\Libraries\Settings;
use App\Services\AuthService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use DateTimeImmutable;
use DateTimeZone;

final class AuthLockoutTest extends CIUnitTestCase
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
        Clock::freeze(new DateTimeImmutable('2026-12-12 01:00:00', new DateTimeZone('UTC')));
        $this->db->table('users')->where('username', 'staf2')->update([
            'failed_login_count' => 0,
            'locked_until'       => null,
        ]);
    }

    protected function tearDown(): void
    {
        Clock::unfreeze();
        parent::tearDown();
    }

    public function testLockoutAfterMaxFailedAttempts(): void
    {
        $auth = new AuthService($this->db, new Settings($this->db), new AuditLogger($this->db), 'Asia/Jakarta');

        for ($i = 0; $i < 5; $i++) {
            $res = $auth->attempt('staf2', 'PasswordSalah123');
            $this->assertFalse($res['ok']);
        }

        // Percobaan ke-6 dengan password BENAR tetap ditolak karena terkunci
        $locked = $auth->attempt('staf2', DemoSeeder::DEMO_PASSWORD);
        $this->assertFalse($locked['ok']);
        $this->assertStringContainsString('dikunci', $locked['message']);

        // Setelah masa lockout (15 menit + 1 detik), login berhasil
        Clock::freeze(new DateTimeImmutable('2026-12-12 01:16:00', new DateTimeZone('UTC')));
        $ok = $auth->attempt('staf2', DemoSeeder::DEMO_PASSWORD);
        $this->assertTrue($ok['ok']);
    }
}
