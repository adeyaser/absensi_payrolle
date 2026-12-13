<?php

declare(strict_types=1);

namespace App\Libraries;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Sumber waktu server (UTC). Dapat dibekukan di tes agar perhitungan telat/anomali deterministik.
 */
final class Clock
{
    private static ?DateTimeImmutable $frozen = null;

    public static function now(): DateTimeImmutable
    {
        return self::$frozen ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public static function freeze(DateTimeImmutable $at): void
    {
        self::$frozen = $at->setTimezone(new DateTimeZone('UTC'));
    }

    public static function unfreeze(): void
    {
        self::$frozen = null;
    }

    /** Format DATETIME(3) untuk MySQL/MariaDB (UTC). */
    public static function toDb(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
    }

    public static function nowDb(): string
    {
        return self::toDb(self::now());
    }
}
