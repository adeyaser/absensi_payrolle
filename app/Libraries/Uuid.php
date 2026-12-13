<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Pembuat UUID di aplikasi.
 * v7 (urut waktu) dipakai untuk tabel tulis-berat (attendances) agar mengurangi page split — database.md §0.
 */
final class Uuid
{
    public static function v4(): string
    {
        $bytes    = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return self::format($bytes);
    }

    public static function v7(?int $unixMs = null): string
    {
        $ms    = $unixMs ?? (int) floor(microtime(true) * 1000);
        $time  = str_pad(pack('J', $ms), 8, "\0", STR_PAD_LEFT);
        $bytes = substr($time, 2, 6) . random_bytes(10);

        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x70);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return self::format($bytes);
    }

    public static function isValid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }

    private static function format(string $bytes): string
    {
        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        );
    }
}
