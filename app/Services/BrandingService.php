<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\AuditLogger;
use App\Libraries\Settings;
use CodeIgniter\Database\BaseConnection;

/**
 * Pengaturan tampilan aplikasi: nama sistem, tagline, logo, warna aksen (preset/hex),
 * warna & gambar latar belakang, jenis font, warna font, serta mode terang/gelap default.
 */
class BrandingService
{
    public const THEME_PRESETS = [
        'teal'    => ['label' => 'Teal',     'c600' => '#0f766e'],
        'blue'    => ['label' => 'iOS Blue', 'c600' => '#007aff'],
        'indigo'  => ['label' => 'Indigo',   'c600' => '#4f46e5'],
        'emerald' => ['label' => 'Emerald',  'c600' => '#059669'],
        'amber'   => ['label' => 'Amber',    'c600' => '#b45309'],
        'rose'    => ['label' => 'Rose',     'c600' => '#be123c'],
        'slate'   => ['label' => 'Graphite', 'c600' => '#334155'],
    ];

    public const THEME_MODES = [
        'system' => 'Ikuti Perangkat',
        'light'  => 'Selalu Terang',
        'dark'   => 'Selalu Gelap',
    ];

    public const FONT_PRESETS = [
        'system'  => [
            'label'  => 'System (SF Pro / Apple)',
            'stack'  => '-apple-system, BlinkMacSystemFont, "SF Pro Text", "SF Pro Display", system-ui, "Segoe UI", Roboto, sans-serif',
            'google' => null,
        ],
        'inter'   => [
            'label'  => 'Inter',
            'stack'  => '"Inter", -apple-system, BlinkMacSystemFont, sans-serif',
            'google' => 'Inter:wght@400;500;600;700',
        ],
        'jakarta' => [
            'label'  => 'Plus Jakarta Sans',
            'stack'  => '"Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, sans-serif',
            'google' => 'Plus+Jakarta+Sans:wght@400;500;600;700',
        ],
        'poppins' => [
            'label'  => 'Poppins',
            'stack'  => '"Poppins", -apple-system, BlinkMacSystemFont, sans-serif',
            'google' => 'Poppins:wght@400;500;600;700',
        ],
        'roboto'  => [
            'label'  => 'Roboto',
            'stack'  => '"Roboto", -apple-system, BlinkMacSystemFont, sans-serif',
            'google' => 'Roboto:wght@400;500;700',
        ],
        'nunito'  => [
            'label'  => 'Nunito',
            'stack'  => '"Nunito", -apple-system, BlinkMacSystemFont, sans-serif',
            'google' => 'Nunito:wght@400;600;700',
        ],
    ];

    private const EFFECTIVE_DATE = '2024-01-01';

    public function __construct(
        private readonly BaseConnection $db,
        private readonly Settings $settings,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function get(): array
    {
        $name        = (string) $this->getOrDefault('app_name', 'Absensi');
        $tagline     = (string) $this->getOrDefault('app_tagline', 'Sistem Absensi & Payroll');
        $logo        = $this->getOrDefault('app_logo_path', null);
        $color       = (string) $this->getOrDefault('app_theme_color', 'teal');
        $accentHex   = $this->normalizeHex($this->getOrDefault('app_accent_hex', null));
        $mode        = (string) $this->getOrDefault('app_theme_mode', 'system');
        $bgColor     = $this->normalizeHex($this->getOrDefault('app_bg_color', null));
        $bgImage     = $this->getOrDefault('app_bg_image_path', null);
        $fontKey     = (string) $this->getOrDefault('app_font_family', 'system');
        $fontColor   = $this->normalizeHex($this->getOrDefault('app_font_color', null));

        if (! isset(self::THEME_PRESETS[$color])) {
            $color = 'teal';
        }
        if (! isset(self::THEME_MODES[$mode])) {
            $mode = 'system';
        }
        if (! isset(self::FONT_PRESETS[$fontKey])) {
            $fontKey = 'system';
        }

        $primaryHex = $accentHex ?? self::THEME_PRESETS[$color]['c600'];
        $palette    = self::derivePalette($primaryHex, $accentHex !== null ? 'Kustom' : self::THEME_PRESETS[$color]['label']);

        return [
            'app_name'      => $name !== '' ? $name : 'Absensi',
            'app_tagline'   => $tagline,
            'logo_path'     => is_string($logo) && $logo !== '' ? $logo : null,
            'theme_color'   => $color,
            'accent_hex'    => $primaryHex,
            'theme_mode'    => $mode,
            'bg_color'      => $bgColor,
            'bg_image_path' => is_string($bgImage) && $bgImage !== '' ? $bgImage : null,
            'font_family'   => $fontKey,
            'font'          => self::FONT_PRESETS[$fontKey],
            'font_color'    => $fontColor,
            'palette'       => $palette,
        ];
    }

    /**
     * Hasilkan blok CSS inline untuk disuntikkan ke <head>.
     */
    public static function buildInlineCss(array $brand): string
    {
        $p    = $brand['palette'];
        $vars = [
            '--color-brand-600:' . $p['c600'],
            '--color-brand-700:' . $p['c700'],
            '--color-brand-800:' . $p['c800'],
            '--color-brand-soft:' . $p['soft'],
            '--font-sans:' . ($brand['font']['stack'] ?? self::FONT_PRESETS['system']['stack']),
        ];

        if (! empty($brand['bg_color'])) {
            $vars[] = '--surface-muted:' . $brand['bg_color'];
        }
        if (! empty($brand['font_color'])) {
            $vars[] = '--ink:' . $brand['font_color'];
        }

        $css = ':root{' . implode(';', $vars) . ';}';

        if (! empty($brand['bg_image_path']) && preg_match('#^assets/uploads/branding/[a-zA-Z0-9._-]+$#', (string) $brand['bg_image_path']) === 1) {
            $url  = base_url($brand['bg_image_path']);
            $css .= "body{background-image:linear-gradient(rgba(242,242,247,0.45),rgba(242,242,247,0.45)),url('{$url}');background-size:cover;background-position:center;background-attachment:fixed;}"
                . ".dark body{background-image:linear-gradient(rgba(0,0,0,0.55),rgba(0,0,0,0.55)),url('{$url}');}";
        }

        return $css;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, error?: string}
     */
    public function update(string $actorUserId, array $input, ?string $newLogoPath = null, ?string $newBgImagePath = null): array
    {
        $name    = trim((string) ($input['app_name'] ?? ''));
        $tagline = trim((string) ($input['app_tagline'] ?? ''));
        $color   = strtolower(trim((string) ($input['theme_color'] ?? 'teal')));
        $mode    = strtolower(trim((string) ($input['theme_mode'] ?? 'system')));
        $fontKey = strtolower(trim((string) ($input['font_family'] ?? 'system')));

        if ($name === '' || mb_strlen($name) > 60) {
            return ['ok' => false, 'error' => 'Nama aplikasi wajib diisi (maks. 60 karakter).'];
        }
        if (mb_strlen($tagline) > 120) {
            return ['ok' => false, 'error' => 'Tagline maksimal 120 karakter.'];
        }
        if (! isset(self::THEME_PRESETS[$color])) {
            $color = 'teal';
        }
        if (! isset(self::THEME_MODES[$mode])) {
            return ['ok' => false, 'error' => 'Mode tema tidak valid.'];
        }
        if (! isset(self::FONT_PRESETS[$fontKey])) {
            return ['ok' => false, 'error' => 'Jenis font tidak valid.'];
        }

        $accentHex = $this->normalizeHex($input['accent_hex'] ?? null);
        // Jika sama persis dengan warna preset, simpan kosong agar tetap mengikuti preset
        if ($accentHex !== null && strtolower($accentHex) === strtolower(self::THEME_PRESETS[$color]['c600'])) {
            $accentHex = '';
        }

        $useCustomBg   = ! empty($input['use_custom_bg_color']);
        $bgColor       = $useCustomBg ? ($this->normalizeHex($input['bg_color'] ?? null) ?? '') : '';
        $useCustomFont = ! empty($input['use_custom_font_color']);
        $fontColor     = $useCustomFont ? ($this->normalizeHex($input['font_color'] ?? null) ?? '') : '';

        $before = $this->get();

        $this->settings->put('app_name', $name, self::EFFECTIVE_DATE);
        $this->settings->put('app_tagline', $tagline, self::EFFECTIVE_DATE);
        $this->settings->put('app_theme_color', $color, self::EFFECTIVE_DATE);
        $this->settings->put('app_accent_hex', $accentHex ?? '', self::EFFECTIVE_DATE);
        $this->settings->put('app_theme_mode', $mode, self::EFFECTIVE_DATE);
        $this->settings->put('app_bg_color', $bgColor, self::EFFECTIVE_DATE);
        $this->settings->put('app_font_family', $fontKey, self::EFFECTIVE_DATE);
        $this->settings->put('app_font_color', $fontColor, self::EFFECTIVE_DATE);

        if ($newLogoPath !== null) {
            $this->deleteBrandingFile($before['logo_path']);
            $this->settings->put('app_logo_path', $newLogoPath, self::EFFECTIVE_DATE);
        }

        if ($newBgImagePath !== null) {
            $this->deleteBrandingFile($before['bg_image_path']);
            $this->settings->put('app_bg_image_path', $newBgImagePath, self::EFFECTIVE_DATE);
        }

        $after = $this->get();
        $this->audit->log($actorUserId, 'setting.branding.update', 'payroll_settings', 'branding', [
            'app_name'      => $before['app_name'],
            'accent_hex'    => $before['accent_hex'],
            'bg_color'      => $before['bg_color'],
            'bg_image_path' => $before['bg_image_path'],
            'font_family'   => $before['font_family'],
            'font_color'    => $before['font_color'],
        ], [
            'app_name'      => $after['app_name'],
            'accent_hex'    => $after['accent_hex'],
            'bg_color'      => $after['bg_color'],
            'bg_image_path' => $after['bg_image_path'],
            'font_family'   => $after['font_family'],
            'font_color'    => $after['font_color'],
        ]);

        return ['ok' => true];
    }

    public function removeLogo(string $actorUserId): void
    {
        $before = $this->get();
        $this->deleteBrandingFile($before['logo_path']);
        $this->settings->put('app_logo_path', '', self::EFFECTIVE_DATE);
        $this->audit->log($actorUserId, 'setting.logo.delete', 'payroll_settings', 'app_logo_path');
    }

    public function removeBgImage(string $actorUserId): void
    {
        $before = $this->get();
        $this->deleteBrandingFile($before['bg_image_path']);
        $this->settings->put('app_bg_image_path', '', self::EFFECTIVE_DATE);
        $this->audit->log($actorUserId, 'setting.bg_image.delete', 'payroll_settings', 'app_bg_image_path');
    }

    public function resetAppearance(string $actorUserId): void
    {
        $before = $this->get();
        $this->deleteBrandingFile($before['bg_image_path']);
        foreach ([
            'app_theme_color'   => 'teal',
            'app_accent_hex'    => '',
            'app_theme_mode'    => 'system',
            'app_bg_color'      => '',
            'app_bg_image_path' => '',
            'app_font_family'   => 'system',
            'app_font_color'    => '',
        ] as $k => $v) {
            $this->settings->put($k, $v, self::EFFECTIVE_DATE);
        }
        $this->audit->log($actorUserId, 'setting.branding.reset', 'payroll_settings', 'branding');
    }

    /**
     * Turunkan warna hover (c700), gelap (c800), dan soft rgba dari hex #RRGGBB.
     *
     * @return array{label: string, c600: string, c700: string, c800: string, soft: string}
     */
    private static function derivePalette(string $hex, string $label): array
    {
        $r = hexdec(substr($hex, 1, 2));
        $g = hexdec(substr($hex, 3, 2));
        $b = hexdec(substr($hex, 5, 2));

        $darken = static fn (int $c, float $f): int => max(0, min(255, (int) round($c * $f)));

        return [
            'label' => $label,
            'c600'  => $hex,
            'c700'  => sprintf('#%02x%02x%02x', $darken($r, 0.85), $darken($g, 0.85), $darken($b, 0.85)),
            'c800'  => sprintf('#%02x%02x%02x', $darken($r, 0.72), $darken($g, 0.72), $darken($b, 0.72)),
            'soft'  => "rgba({$r}, {$g}, {$b}, 0.12)",
        ];
    }

    private function normalizeHex(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $v = strtolower(trim($value));

        return preg_match('/^#[0-9a-f]{6}$/', $v) === 1 ? $v : null;
    }

    private function getOrDefault(string $key, mixed $default): mixed
    {
        try {
            return $this->settings->get($key);
        } catch (\RuntimeException) {
            return $default;
        }
    }

    private function deleteBrandingFile(?string $relativePath): void
    {
        if ($relativePath === null || ! str_starts_with($relativePath, 'assets/uploads/branding/')) {
            return;
        }
        $abs = FCPATH . $relativePath;
        if (is_file($abs)) {
            @unlink($abs);
        }
    }
}
