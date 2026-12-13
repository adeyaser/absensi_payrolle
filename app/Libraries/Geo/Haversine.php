<?php

declare(strict_types=1);

namespace App\Libraries\Geo;

/**
 * Jarak great-circle (meter) dengan rumus Haversine — agen.md §6.1.
 * Dihitung di SERVER; hasil di klien hanya pratinjau.
 */
final class Haversine
{
    public const EARTH_RADIUS_M = 6371000.0;

    public static function distanceMeters(float $latA, float $lngA, float $latB, float $lngB): float
    {
        $dLat = deg2rad($latB - $latA);
        $dLng = deg2rad($lngB - $lngA);

        $h = sin($dLat / 2) ** 2
            + cos(deg2rad($latA)) * cos(deg2rad($latB)) * sin($dLng / 2) ** 2;

        // min() melindungi dari error pembulatan (h sedikit > 1) pada titik antipode.
        return 2 * self::EARTH_RADIUS_M * asin(min(1.0, sqrt($h)));
    }
}
