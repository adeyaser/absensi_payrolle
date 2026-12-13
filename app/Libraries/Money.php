<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Aritmetika desimal presisi berbasis BCMath (pengganti decimal.js di PHP — antislop.md §2).
 * Semua angka uang dan pajak diproses sebagai string desimal, TIDAK PERNAH float.
 */
final class Money
{
    public const INTERNAL_SCALE = 8;
    public const DB_SCALE       = 2;

    public static function of(int|string $value): string
    {
        return bcadd((string) $value, '0', self::INTERNAL_SCALE);
    }

    public static function add(string $a, string $b): string
    {
        return bcadd($a, $b, self::INTERNAL_SCALE);
    }

    public static function sub(string $a, string $b): string
    {
        return bcsub($a, $b, self::INTERNAL_SCALE);
    }

    public static function mul(string $a, string $b): string
    {
        return bcmul($a, $b, self::INTERNAL_SCALE);
    }

    public static function div(string $a, string $b): string
    {
        if (bccomp($b, '0', self::INTERNAL_SCALE) === 0) {
            throw new \DivisionByZeroError('Pembagi nol pada perhitungan uang.');
        }

        return bcdiv($a, $b, self::INTERNAL_SCALE);
    }

    public static function pct(string $amount, string $percent): string
    {
        return self::div(self::mul($amount, $percent), '100');
    }

    public static function min(string $a, string $b): string
    {
        return bccomp($a, $b, self::INTERNAL_SCALE) <= 0 ? $a : $b;
    }

    public static function max(string $a, string $b): string
    {
        return bccomp($a, $b, self::INTERNAL_SCALE) >= 0 ? $a : $b;
    }

    public static function cmp(string $a, string $b): int
    {
        return bccomp($a, $b, self::INTERNAL_SCALE);
    }

    /**
     * Pembulatan half-up ke kelipatan rupiah tertentu (mis. unit=1 → rupiah terdekat) lalu format DECIMAL(14,2).
     */
    public static function round(string $value, int $unit = 1): string
    {
        $unitStr = (string) max(1, $unit);
        $scaled  = bcdiv($value, $unitStr, self::INTERNAL_SCALE);

        $isNegative = str_starts_with($scaled, '-');
        $half       = $isNegative ? '-0.5' : '0.5';
        $shifted    = bcadd($scaled, $half, self::INTERNAL_SCALE);
        $intPart    = bcadd($shifted, '0', 0);

        return bcmul($intPart, $unitStr, self::DB_SCALE);
    }

    /**
     * Pembulatan ke bawah ribuan penuh (aturan PKP Pasal 17 UU PPh).
     */
    public static function floorToThousand(string $value): string
    {
        if (self::cmp($value, '0') <= 0) {
            return '0.00';
        }

        $thousands = bcdiv($value, '1000', 0);

        return bcmul($thousands, '1000', self::DB_SCALE);
    }

    public static function toDb(string $value): string
    {
        return bcadd($value, '0', self::DB_SCALE);
    }
}
