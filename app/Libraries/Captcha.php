<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * CAPTCHA gambar self-hosted berbasis PHP GD (tanpa ketergantungan API eksternal).
 * Disimpan sebagai hash di session (sekali pakai, kedaluwarsa 5 menit).
 */
final class Captcha
{
    private const ALPHABET   = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const SESSION_H  = 'login_captcha_hash';
    private const SESSION_E  = 'login_captcha_exp';
    private const TTL_SEC    = 300;

    public static function generate(int $length = 5): string
    {
        $max  = strlen(self::ALPHABET) - 1;
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= self::ALPHABET[random_int(0, $max)];
        }

        $session = session();
        $session->set(self::SESSION_H, hash('sha256', strtolower($code)));
        $session->set(self::SESSION_E, time() + self::TTL_SEC);

        return $code;
    }

    public static function verify(?string $input): bool
    {
        $session  = session();
        $expected = $session->get(self::SESSION_H);
        $exp      = (int) ($session->get(self::SESSION_E) ?? 0);

        // Hapus segera agar satu CAPTCHA hanya bisa dicoba sekali (anti-replay)
        $session->remove([self::SESSION_H, self::SESSION_E]);

        if (! is_string($expected) || $expected === '' || time() > $exp) {
            return false;
        }

        $clean = strtolower(trim((string) $input));
        if ($clean === '') {
            return false;
        }

        return hash_equals($expected, hash('sha256', $clean));
    }

    public static function renderPng(string $code): string
    {
        $w   = 160;
        $h   = 48;
        $img = imagecreatetruecolor($w, $h);

        $bg = imagecolorallocate($img, 248, 250, 252);
        imagefilledrectangle($img, 0, 0, $w, $h, $bg);

        // Garis gangguan halus
        for ($i = 0; $i < 6; $i++) {
            $lineCol = imagecolorallocate($img, random_int(175, 215), random_int(185, 220), random_int(195, 225));
            imageline($img, random_int(0, $w), random_int(0, $h), random_int(0, $w), random_int(0, $h), $lineCol);
        }

        // Titik gangguan halus
        for ($i = 0; $i < 60; $i++) {
            $dotCol = imagecolorallocate($img, random_int(160, 210), random_int(170, 215), random_int(180, 220));
            imagesetpixel($img, random_int(0, $w - 1), random_int(0, $h - 1), $dotCol);
        }

        // Gambar karakter dengan sedikit variasi posisi & warna gelap kontras tinggi
        $len  = strlen($code);
        $step = (int) floor(($w - 28) / max(1, $len));
        for ($i = 0; $i < $len; $i++) {
            $txtCol = imagecolorallocate($img, random_int(15, 45), random_int(55, 105), random_int(65, 110));
            $x      = 16 + ($i * $step) + random_int(-2, 3);
            $y      = random_int(12, 20);
            // Gambar 2x geser 1px agar tampak lebih tebal & jelas dibaca
            imagestring($img, 5, $x, $y, $code[$i], $txtCol);
            imagestring($img, 5, $x + 1, $y, $code[$i], $txtCol);
        }

        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        return $png;
    }
}
