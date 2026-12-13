<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Seeds\DemoSeeder;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class HttpAclFeatureTest extends CIUnitTestCase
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

    public function testLoginPageLoadsAndUnauthenticatedRedirects(): void
    {
        $login = $this->get('/login');
        $login->assertOK();
        $login->assertSee('Username atau Email');

        $dash = $this->get('/dashboard');
        $dash->assertRedirectTo('/login');
    }

    public function testStaffForbiddenFromCreatingLocationWhileAdminAllowed(): void
    {
        $stafId  = $this->userId('staf');
        $adminId = $this->userId('admin');

        $resStaff = $this->withSession(['user_id' => $stafId])->get('/locations/new');
        $resStaff->assertStatus(403);

        $resAdmin = $this->withSession(['user_id' => $adminId])->get('/locations/new');
        $resAdmin->assertOK();
        $resAdmin->assertSee('Tambah Titik Absensi');
    }

    public function testApiReturns401WhenUnauthenticated(): void
    {
        $res = $this->withHeaders(['Accept' => 'application/json'])->get('/api/face/challenge');
        $res->assertStatus(401);
    }

    public function testCaptchaEndpointAndOneTimeVerification(): void
    {
        $res = $this->get('/captcha');
        $res->assertOK();
        $res->assertHeader('Content-Type', 'image/png');

        $code = \App\Libraries\Captcha::generate(5);
        $this->assertTrue(\App\Libraries\Captcha::verify(strtolower($code)));
        // Anti-replay: kode yang sama tidak boleh berlaku dua kali
        $this->assertFalse(\App\Libraries\Captcha::verify($code));
    }

    private function userId(string $username): string
    {
        $row = $this->db->table('users')->select('id')->where('username', $username)->get()->getRowArray();
        $this->assertNotNull($row);

        return $row['id'];
    }
}
