<?php

declare(strict_types=1);

namespace App\Libraries\Geo;

/**
 * Logika murni geofence: pilih titik terdekat, lolos bila jarak ≤ radius DAN akurasi ≤ batas.
 * Tidak menyentuh database agar mudah dites (tepat 100 m, 100,1 m, akurasi buruk, multi-titik).
 */
final class Geofence
{
    /**
     * @param list<array<string, mixed>> $locations Baris attendance_locations aktif yang ditugaskan
     */
    public static function evaluate(float $lat, float $lng, float $accuracyMeters, array $locations, float $maxAccuracyMeters): GeofenceResult
    {
        if ($locations === []) {
            return new GeofenceResult(GeofenceResult::NO_LOCATION, null, null, $accuracyMeters, $maxAccuracyMeters);
        }

        $nearest  = null;
        $distance = INF;

        foreach ($locations as $location) {
            $d = Haversine::distanceMeters($lat, $lng, (float) $location['latitude'], (float) $location['longitude']);

            if ($d < $distance) {
                $distance = $d;
                $nearest  = $location;
            }
        }

        // Akurasi diperiksa lebih dulu: koordinat yang tidak akurat tidak bisa dipercaya untuk keputusan radius.
        if ($accuracyMeters > $maxAccuracyMeters) {
            return new GeofenceResult(GeofenceResult::LOW_ACCURACY, $nearest, $distance, $accuracyMeters, $maxAccuracyMeters);
        }

        $code = $distance <= (float) $nearest['radius_m'] ? GeofenceResult::OK : GeofenceResult::OUTSIDE_RADIUS;

        return new GeofenceResult($code, $nearest, $distance, $accuracyMeters, $maxAccuracyMeters);
    }
}
