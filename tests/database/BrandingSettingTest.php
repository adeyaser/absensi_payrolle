<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Database\Seeds\DemoSeeder;
use App\Libraries\AuditLogger;
use App\Libraries\Settings;
use App\Services\BrandingService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class BrandingSettingTest extends CIUnitTestCase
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

    public function testUpdateBrandingAndAclEnforcement(): void
    {
        $stafId  = $this->userId('staf');
        $adminId = $this->userId('admin');

        // Staf dilarang mengakses pengaturan sistem
        $this->withSession(['user_id' => $stafId])->get('/settings')->assertStatus(403);

        // Admin diperbolehkan membuka halaman pengaturan
        $this->withSession(['user_id' => $adminId])->get('/settings')->assertOK();

        $svc = new BrandingService($this->db, service('settings'), new AuditLogger($this->db));
        $res = $svc->update($adminId, [
            'app_name'              => 'Absensi Nusantara',
            'app_tagline'           => 'Portal HR Internal',
            'theme_color'           => 'blue',
            'accent_hex'            => '#1d4ed8',
            'theme_mode'            => 'dark',
            'use_custom_bg_color'   => '1',
            'bg_color'              => '#eef2ff',
            'font_family'           => 'jakarta',
            'use_custom_font_color' => '1',
            'font_color'            => '#1e293b',
        ]);
        $this->assertTrue($res['ok']);

        $current = $svc->get();
        $this->assertSame('Absensi Nusantara', $current['app_name']);
        $this->assertSame('#1d4ed8', $current['palette']['c600']);
        $this->assertSame('#eef2ff', $current['bg_color']);
        $this->assertSame('jakarta', $current['font_family']);
        $this->assertSame('#1e293b', $current['font_color']);

        $css = BrandingService::buildInlineCss($current);
        $this->assertStringContainsString('--surface-muted:#eef2ff', $css);
        $this->assertStringContainsString('--ink:#1e293b', $css);
        $this->assertStringContainsString('Plus Jakarta Sans', $css);

        // Halaman login (tamu) langsung menampilkan nama sistem baru
        $login = $this->withSession([])->get('/login');
        $login->assertOK();
        $login->assertSee('Absensi Nusantara');

        // Reset tampilan & kembalikan default di DB tes
        $svc->resetAppearance($adminId);
        $svc->update($adminId, ['app_name' => 'Absensi', 'app_tagline' => 'Sistem Absensi & Payroll', 'theme_color' => 'teal', 'theme_mode' => 'system']);
        $this->assertNull($svc->get()['bg_color']);
        $this->assertSame('system', $svc->get()['font_family']);
    }

    private function userId(string $username): string
    {
        $row = $this->db->table('users')->select('id')->where('username', $username)->get()->getRowArray();
        $this->assertNotNull($row);

        return $row['id'];
    }
}
