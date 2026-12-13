<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Libraries\Settings;
use App\Libraries\Uuid;
use CodeIgniter\Database\Seeder;

/**
 * Parameter operasional absensi (payroll_settings) + shift default.
 *
 * Asumsi (perlu konfirmasi pemilik produk, lihat agen.md §9):
 * - Hari kerja Senin–Jumat (5 hari).
 * - face_threshold 0,55 untuk skor = 1 − jarak Euclidean descriptor face-api.js (128-d).
 *   Nilai ini BELUM dikalibrasi (FAR/FRR) — implementation-plan.md §2B.
 * - Kecepatan perpindahan wajar maks. 120 km/jam antar-absen.
 */
class SettingSeeder extends Seeder
{
    private const EFFECTIVE_FROM = '2026-01-01';

    public function run(): void
    {
        $shift = $this->db->table('shifts')->where('name', 'Reguler')->get()->getRowArray();

        if ($shift === null) {
            $shiftId = Uuid::v4();
            $this->db->table('shifts')->insert([
                'id'                 => $shiftId,
                'name'               => 'Reguler',
                'start_time'         => '08:00:00',
                'end_time'           => '17:00:00',
                'late_tolerance_min' => 10,
                'crosses_midnight'   => 0,
            ]);
        } else {
            $shiftId = $shift['id'];
        }

        $defaults = [
            'max_gps_accuracy_m'        => 50,
            'location_radius_default_m' => 100,
            'face_threshold'            => 0.55,
            'face_max_attempts'         => 3,
            'face_model_version'        => 'faceapi-resnet34-128',
            'consent_text_version'      => 'v1',
            'clock_skew_max_sec'        => 120,
            'max_travel_speed_kmh'      => 120,
            'liveness_challenge_ttl_sec' => 120,
            'work_days'                 => [1, 2, 3, 4, 5],
            'default_shift_id'          => $shiftId,
            'login_max_attempts'        => 5,
            'login_lockout_minutes'     => 15,
        ];

        $settings = new Settings($this->db);

        foreach ($defaults as $key => $value) {
            $exists = $this->db->table('payroll_settings')->where('key', $key)->countAllResults() > 0;

            if (! $exists) {
                $settings->put($key, $value, self::EFFECTIVE_FROM);
            }
        }
    }
}
