<?php

declare(strict_types=1);

namespace App\Libraries\Geo;

/**
 * Hasil evaluasi geofence terhadap Titik Absensi yang ditugaskan.
 */
final class GeofenceResult
{
    public const OK              = 'OK';
    public const NO_LOCATION     = 'NO_LOCATION';
    public const OUTSIDE_RADIUS  = 'OUTSIDE_RADIUS';
    public const LOW_ACCURACY    = 'LOW_ACCURACY';

    /**
     * @param array<string, mixed>|null $location Titik terdekat (baris attendance_locations)
     */
    public function __construct(
        public readonly string $code,
        public readonly ?array $location,
        public readonly ?float $distanceMeters,
        public readonly float $accuracyMeters,
        public readonly float $maxAccuracyMeters,
    ) {
    }

    public function passed(): bool
    {
        return $this->code === self::OK;
    }

    /** Pesan spesifik untuk pengguna (antislop.md §8). */
    public function message(): string
    {
        return match ($this->code) {
            self::OK => sprintf(
                'Anda di dalam area %s (%s m dari titik).',
                $this->location['name'] ?? '-',
                number_format((float) $this->distanceMeters, 0, ',', '.'),
            ),
            self::NO_LOCATION => 'Anda belum ditugaskan ke Titik Absensi mana pun yang aktif hari ini. Hubungi Admin.',
            self::OUTSIDE_RADIUS => sprintf(
                'Anda %s m dari %s. Dekati titik absen (maks. %d m) lalu coba lagi.',
                number_format((float) $this->distanceMeters, 0, ',', '.'),
                $this->location['name'] ?? 'Titik Absensi',
                (int) ($this->location['radius_m'] ?? 0),
            ),
            self::LOW_ACCURACY => sprintf(
                'Akurasi GPS ±%s m terlalu rendah (maks. %s m). Pindah ke area terbuka, aktifkan mode akurasi tinggi, lalu coba lagi.',
                number_format($this->accuracyMeters, 0, ',', '.'),
                number_format($this->maxAccuracyMeters, 0, ',', '.'),
            ),
            default => 'Lokasi tidak dapat diverifikasi.',
        };
    }
}
