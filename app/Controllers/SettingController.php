<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\BrandingService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

class SettingController extends BaseController
{
    private const ALLOWED_LOGO_MIME = ['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml'];
    private const ALLOWED_BG_MIME   = ['image/png', 'image/jpeg', 'image/webp'];

    private function brandingService(): BrandingService
    {
        return new BrandingService(db_connect(), service('settings'), service('audit'));
    }

    /**
     * Web App Manifest dinamis agar ikon, nama, warna tema, dan splash screen PWA
     * otomatis mengikuti Logo & Nama Sistem dari halaman Pengaturan.
     */
    public function manifest(): ResponseInterface
    {
        $brand     = $this->brandingService()->get();
        $appName   = (string) ($brand['app_name'] ?? 'Absensi');
        $shortName = mb_strlen($appName) > 20 ? mb_substr($appName, 0, 20) : $appName;
        $tagline   = trim((string) ($brand['app_tagline'] ?? ''));
        $themeHex  = (string) ($brand['palette']['c600'] ?? '#0f766e');
        $bgHex     = ! empty($brand['bg_color']) ? (string) $brand['bg_color'] : '#f8fafc';

        $logoVer = '1';
        if (! empty($brand['logo_path'])) {
            $relPath  = ltrim((string) $brand['logo_path'], '/');
            $fullPath = FCPATH . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
            if (is_file($fullPath)) {
                $logoVer = (string) (@filemtime($fullPath) ?: '1');
            }
        }
        $vHash = substr(md5($appName . '|' . $themeHex . '|' . $logoVer), 0, 8);

        // Gunakan ikon PNG persegi 192x192 & 512x512 agar Chrome/Android/Edge selalu memenuhi syarat install PWA
        $icons = [
            [
                'src'     => base_url('pwa-icon/192.png') . '?v=' . $vHash,
                'sizes'   => '192x192',
                'type'    => 'image/png',
                'purpose' => 'any',
            ],
            [
                'src'     => base_url('pwa-icon/512.png') . '?v=' . $vHash,
                'sizes'   => '512x512',
                'type'    => 'image/png',
                'purpose' => 'any maskable',
            ],
        ];

        $manifest = [
            'id'               => rtrim(base_url(), '/') . '/',
            'name'             => $appName,
            'short_name'       => $shortName,
            'description'      => $tagline !== '' ? $tagline : 'Aplikasi absensi geofence dan verifikasi wajah.',
            'start_url'        => base_url('attendance'),
            'scope'            => rtrim(base_url(), '/') . '/',
            'display'          => 'standalone',
            'background_color' => $bgHex,
            'theme_color'      => $themeHex,
            'lang'             => 'id',
            'icons'            => $icons,
        ];

        return $this->response
            ->setHeader('Content-Type', 'application/manifest+json; charset=utf-8')
            ->setHeader('Cache-Control', 'no-cache, must-revalidate')
            ->setBody((string) json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    /**
     * Hasilkan ikon PNG persegi (192x192 atau 512x512) dari Logo Pengaturan (atau monogram warna tema).
     * Diperlukan agar Chrome/Edge/Android selalu memicu event beforeinstallprompt & splash screen native.
     */
    public function pwaIcon(int $size): ResponseInterface
    {
        $size  = in_array($size, [192, 512], true) ? $size : 192;
        $brand = $this->brandingService()->get();

        $img = imagecreatetruecolor($size, $size);
        imagealphablending($img, true);
        imagesavealpha($img, true);

        $themeHex = ltrim((string) ($brand['palette']['c600'] ?? '#0f766e'), '#');
        $r        = hexdec(substr($themeHex, 0, 2));
        $g        = hexdec(substr($themeHex, 2, 2));
        $b        = hexdec(substr($themeHex, 4, 2));

        $drawnLogo = false;
        if (! empty($brand['logo_path'])) {
            $relPath  = ltrim((string) $brand['logo_path'], '/');
            $fullPath = FCPATH . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
            if (is_file($fullPath)) {
                $raw = @file_get_contents($fullPath);
                $src = $raw !== false ? @imagecreatefromstring($raw) : false;
                if ($src !== false) {
                    $white = imagecolorallocate($img, 255, 255, 255);
                    imagefilledrectangle($img, 0, 0, $size, $size, $white);

                    $sw    = imagesx($src);
                    $sh    = imagesy($src);
                    $pad   = (int) round($size * 0.12);
                    $maxW  = $size - $pad * 2;
                    $maxH  = $size - $pad * 2;
                    $scale = min($maxW / max(1, $sw), $maxH / max(1, $sh));
                    $dw    = max(1, (int) round($sw * $scale));
                    $dh    = max(1, (int) round($sh * $scale));
                    $dx    = (int) round(($size - $dw) / 2);
                    $dy    = (int) round(($size - $dh) / 2);

                    imagecopyresampled($img, $src, $dx, $dy, 0, 0, $dw, $dh, $sw, $sh);
                    imagedestroy($src);
                    $drawnLogo = true;
                }
            }
        }

        if (! $drawnLogo) {
            $bgColor = imagecolorallocate($img, $r, $g, $b);
            imagefilledrectangle($img, 0, 0, $size, $size, $bgColor);

            $white = imagecolorallocate($img, 255, 255, 255);
            $ini   = mb_strtoupper(mb_substr((string) ($brand['app_name'] ?? 'A'), 0, 1));
            $font  = 5;
            $fw    = imagefontwidth($font);
            $fh    = imagefontheight($font);
            // Gambar huruf monogram di tengah menggunakan bitmap skala
            $tmp   = imagecreatetruecolor($fw + 4, $fh + 4);
            $tBg   = imagecolorallocate($tmp, $r, $g, $b);
            $tFg   = imagecolorallocate($tmp, 255, 255, 255);
            imagefilledrectangle($tmp, 0, 0, $fw + 4, $fh + 4, $tBg);
            imagestring($tmp, $font, 2, 2, $ini, $tFg);
            $box = (int) round($size * 0.55);
            $off = (int) round(($size - $box) / 2);
            imagecopyresized($img, $tmp, $off, $off, 0, 0, $box, $box, $fw + 4, $fh + 4);
            imagedestroy($tmp);
        }

        ob_start();
        imagepng($img, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        return $this->response
            ->setHeader('Content-Type', 'image/png')
            ->setHeader('Cache-Control', 'public, max-age=86400')
            ->setBody($png);
    }

    public function index(): string
    {
        $db       = db_connect();
        $settings = service('settings');

        return $this->render('settings/index', [
            'pageTitle'      => 'Pengaturan Sistem',
            'activeMenu'     => 'settings',
            'themePresets'   => BrandingService::THEME_PRESETS,
            'themeModes'     => BrandingService::THEME_MODES,
            'fontPresets'    => BrandingService::FONT_PRESETS,
            'maxGpsAccuracy' => $settings->int('max_gps_accuracy_m'),
            'defaultShiftId' => (string) $settings->get('default_shift_id'),
            'workDays'       => array_map('intval', (array) $settings->get('work_days')),
            'shifts'         => $db->table('shifts')->orderBy('name', 'ASC')->get()->getResultArray(),
        ]);
    }

    public function updateBranding(): RedirectResponse
    {
        $logo = $this->handleUpload('logo', 'logo_', self::ALLOWED_LOGO_MIME, 1);
        if ($logo['error'] !== null) {
            return redirect()->back()->withInput()->with('error', $logo['error']);
        }

        $bg = $this->handleUpload('bg_image', 'bg_', self::ALLOWED_BG_MIME, 2);
        if ($bg['error'] !== null) {
            return redirect()->back()->withInput()->with('error', $bg['error']);
        }

        $res = $this->brandingService()->update(
            $this->currentUser()->id,
            $this->request->getPost(),
            $logo['path'],
            $bg['path'],
        );

        if (! $res['ok']) {
            return redirect()->back()->withInput()->with('error', $res['error']);
        }

        return redirect()->to('/settings')->with('success', 'Pengaturan tampilan dan nama sistem berhasil disimpan.');
    }

    public function deleteLogo(): RedirectResponse
    {
        $this->brandingService()->removeLogo($this->currentUser()->id);

        return redirect()->to('/settings')->with('success', 'Logo dikembalikan ke default.');
    }

    public function deleteBgImage(): RedirectResponse
    {
        $this->brandingService()->removeBgImage($this->currentUser()->id);

        return redirect()->to('/settings')->with('success', 'Gambar latar belakang dihapus.');
    }

    public function resetTheme(): RedirectResponse
    {
        $this->brandingService()->resetAppearance($this->currentUser()->id);

        return redirect()->to('/settings')->with('success', 'Warna, font, dan latar belakang dikembalikan ke bawaan.');
    }

    public function updateAttendanceSettings(): RedirectResponse
    {
        $maxAcc = filter_var($this->request->getPost('max_gps_accuracy_m'), FILTER_VALIDATE_INT);

        if ($maxAcc === false || $maxAcc < 10 || $maxAcc > 1000) {
            return redirect()->back()->withInput()->with('error', 'Batas akurasi GPS harus antara 10 m hingga 1.000 m.');
        }

        $settings = service('settings');
        $before   = $settings->int('max_gps_accuracy_m');
        $today    = date('Y-m-d');

        $settings->put('max_gps_accuracy_m', $maxAcc, $today);
        service('audit')->log(
            $this->currentUser()->id,
            'setting.attendance.update',
            'payroll_settings',
            'max_gps_accuracy_m',
            ['max_gps_accuracy_m' => $before],
            ['max_gps_accuracy_m' => $maxAcc, 'effective_from' => $today],
        );

        return redirect()->to('/settings')->with('success', "Batas akurasi GPS diperbarui menjadi {$maxAcc} m.");
    }

    public function updateShift(string $id): RedirectResponse
    {
        $db    = db_connect();
        $shift = $db->table('shifts')->where('id', $id)->get()->getRowArray();
        if ($shift === null) {
            return redirect()->to('/settings')->with('error', 'Shift tidak ditemukan.');
        }

        $parsed = $this->parseShiftInput();
        if ($parsed['error'] !== null) {
            return redirect()->back()->withInput()->with('error', $parsed['error']);
        }

        $db->table('shifts')->where('id', $id)->update($parsed['data']);

        if (! empty($this->request->getPost('set_as_default'))) {
            service('settings')->put('default_shift_id', $id, date('Y-m-d'));
        }

        service('audit')->log($this->currentUser()->id, 'setting.shift.update', 'shifts', $id, $shift, $parsed['data']);

        return redirect()->to('/settings')->with('success', "Shift '{$parsed['data']['name']}' berhasil diperbarui.");
    }

    public function createShift(): RedirectResponse
    {
        $parsed = $this->parseShiftInput();
        if ($parsed['error'] !== null) {
            return redirect()->back()->withInput()->with('error', $parsed['error']);
        }

        $id = \App\Libraries\Uuid::v4();
        db_connect()->table('shifts')->insert(['id' => $id] + $parsed['data']);

        if (! empty($this->request->getPost('set_as_default'))) {
            service('settings')->put('default_shift_id', $id, date('Y-m-d'));
        }

        service('audit')->log($this->currentUser()->id, 'setting.shift.create', 'shifts', $id, null, $parsed['data']);

        return redirect()->to('/settings')->with('success', "Shift '{$parsed['data']['name']}' berhasil ditambahkan.");
    }

    public function updateWorkDays(): RedirectResponse
    {
        $raw  = (array) $this->request->getPost('work_days');
        $days = array_values(array_unique(array_filter(
            array_map('intval', $raw),
            static fn (int $d) => $d >= 1 && $d <= 7,
        )));
        sort($days);

        if ($days === []) {
            return redirect()->back()->with('error', 'Pilih minimal 1 hari kerja.');
        }

        $settings = service('settings');
        $before   = $settings->get('work_days');
        $settings->put('work_days', $days, date('Y-m-d'));

        service('audit')->log($this->currentUser()->id, 'setting.workdays.update', 'payroll_settings', 'work_days', ['work_days' => $before], ['work_days' => $days]);

        return redirect()->to('/settings')->with('success', 'Hari kerja aktif berhasil diperbarui.');
    }

    /**
     * @return array{error: ?string, data: array<string, mixed>}
     */
    private function parseShiftInput(): array
    {
        $name      = trim((string) $this->request->getPost('name'));
        $startTime = trim((string) $this->request->getPost('start_time'));
        $endTime   = trim((string) $this->request->getPost('end_time'));
        $tolerance = filter_var($this->request->getPost('late_tolerance_min'), FILTER_VALIDATE_INT);

        if ($name === '' || mb_strlen($name) > 60) {
            return ['error' => 'Nama shift wajib diisi (maks. 60 karakter).', 'data' => []];
        }
        if (! preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $startTime) || ! preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $endTime)) {
            return ['error' => 'Format jam masuk dan jam pulang harus JJ:MM.', 'data' => []];
        }
        if ($tolerance === false || $tolerance < 0 || $tolerance > 180) {
            return ['error' => 'Toleransi keterlambatan harus antara 0 hingga 180 menit.', 'data' => []];
        }

        return [
            'error' => null,
            'data'  => [
                'name'               => $name,
                'start_time'         => strlen($startTime) === 5 ? $startTime . ':00' : $startTime,
                'end_time'           => strlen($endTime) === 5 ? $endTime . ':00' : $endTime,
                'late_tolerance_min' => $tolerance,
                'crosses_midnight'   => ! empty($this->request->getPost('crosses_midnight')) ? 1 : 0,
            ],
        ];
    }

    /**
     * @param list<string> $allowedMimes
     *
     * @return array{path: ?string, error: ?string}
     */
    private function handleUpload(string $field, string $prefix, array $allowedMimes, int $maxMb): array
    {
        $file = $this->request->getFile($field);
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return ['path' => null, 'error' => null];
        }
        if (! $file->isValid()) {
            return ['path' => null, 'error' => "File {$field} gagal diunggah."];
        }
        if ($file->getSizeByUnit('mb') > $maxMb) {
            return ['path' => null, 'error' => "Ukuran file {$field} maksimal {$maxMb} MB."];
        }
        if (! in_array($file->getMimeType(), $allowedMimes, true)) {
            return ['path' => null, 'error' => "Format file {$field} tidak didukung."];
        }

        $relDir = 'assets/uploads/branding';
        $absDir = FCPATH . $relDir;
        if (! is_dir($absDir) && ! mkdir($absDir, 0755, true) && ! is_dir($absDir)) {
            return ['path' => null, 'error' => 'Gagal menyiapkan folder penyimpanan gambar.'];
        }

        $newName = $prefix . bin2hex(random_bytes(6)) . '.' . strtolower($file->getClientExtension());
        $file->move($absDir, $newName);

        return ['path' => $relDir . '/' . $newName, 'error' => null];
    }
}
