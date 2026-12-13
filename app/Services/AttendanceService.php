<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\AuditLogger;
use App\Libraries\Auth\CurrentUser;
use App\Libraries\Clock;
use App\Libraries\Geo\Geofence;
use App\Libraries\Geo\Haversine;
use App\Libraries\Settings;
use App\Libraries\Uuid;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Alur absensi end-to-end di server (agen.md §6.1).
 * Waktu dari server (Clock::now()), jarak dihitung di server, foto disimpan di writable/uploads (privat).
 */
class AttendanceService
{
    public const MAX_PHOTO_BYTES = 2 * 1024 * 1024;

    public function __construct(
        private readonly BaseConnection $db,
        private readonly LocationService $locations,
        private readonly FaceService $face,
        private readonly DeviceService $devices,
        private readonly Settings $settings,
        private readonly AuditLogger $audit,
        private readonly string $displayTimezone,
    ) {
    }

    /**
     * Pratinjau jarak & status lokasi untuk chip real-time di UI (tetap diverifikasi ulang saat submit).
     *
     * @return array<string, mixed>
     */
    public function previewGeofence(string $employeeId, float $lat, float $lng, float $accuracy): array
    {
        $maxAcc = $this->settings->float('max_gps_accuracy_m');
        $locs   = $this->locations->activeForEmployee($employeeId);
        $res    = Geofence::evaluate($lat, $lng, $accuracy, $locs, $maxAcc);

        return [
            'ok'           => $res->passed(),
            'code'         => $res->code,
            'message'      => $res->message(),
            'location'     => $res->location ? ['id' => $res->location['id'], 'name' => $res->location['name'], 'radius_m' => (int) $res->location['radius_m']] : null,
            'distance_m'   => $res->distanceMeters !== null ? round($res->distanceMeters, 1) : null,
            'accuracy_m'   => round($accuracy, 1),
            'max_accuracy' => $maxAcc,
        ];
    }

    /**
     * Catat absen masuk/pulang (POST /api/attendance/check).
     *
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, status_code: int, code: string, message: string, attendance?: array<string, mixed>, attempts_left?: int}
     */
    public function check(CurrentUser $actor, array $input): array
    {
        if ($actor->employeeId === null) {
            return ['ok' => false, 'status_code' => 422, 'code' => 'NO_EMPLOYEE', 'message' => 'Akun Anda belum terhubung dengan data karyawan. Hubungi Admin.'];
        }

        $type = strtoupper(trim((string) ($input['type'] ?? '')));
        if (! in_array($type, ['CHECK_IN', 'CHECK_OUT'], true)) {
            return ['ok' => false, 'status_code' => 422, 'code' => 'INVALID_TYPE', 'message' => 'Jenis absen harus CHECK_IN atau CHECK_OUT.'];
        }

        $lat      = filter_var($input['lat'] ?? null, FILTER_VALIDATE_FLOAT);
        $lng      = filter_var($input['lng'] ?? null, FILTER_VALIDATE_FLOAT);
        $accuracy = filter_var($input['accuracy'] ?? null, FILTER_VALIDATE_FLOAT);

        if ($lat === false || $lng === false || $accuracy === false || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || $accuracy < 0) {
            return ['ok' => false, 'status_code' => 422, 'code' => 'INVALID_COORDS', 'message' => 'Koordinat GPS atau akurasi tidak valid.'];
        }

        $offlineQueued = (bool) ($input['offline_queued'] ?? false);
        $serverNow     = Clock::now();
        $flags         = [];

        // 1. Cek perangkat
        $deviceId    = null;
        $fingerprint = trim((string) ($input['device_fingerprint'] ?? ''));
        if ($fingerprint !== '') {
            $device = $this->devices->touch($actor->id, $fingerprint, trim((string) ($input['device_label'] ?? '')) ?: null);
            if ($device !== null) {
                if ($device['status'] === 'REVOKED') {
                    return ['ok' => false, 'status_code' => 403, 'code' => 'DEVICE_REVOKED', 'message' => 'Perangkat ini telah dicabut aksesnya oleh Admin.'];
                }
                $deviceId = $device['id'];
                if ($device['status'] === 'PENDING') {
                    $flags[] = 'UNAPPROVED_DEVICE';
                }
            }
        }

        // 2. Geofence di server
        $maxAcc = $this->settings->float('max_gps_accuracy_m');
        $locs   = $this->locations->activeForEmployee($actor->employeeId);
        $geo    = Geofence::evaluate((float) $lat, (float) $lng, (float) $accuracy, $locs, $maxAcc);

        if (! $geo->passed() && ! $offlineQueued) {
            return ['ok' => false, 'status_code' => 422, 'code' => $geo->code, 'message' => $geo->message()];
        }

        if (! $geo->passed() && $offlineQueued) {
            $flags[] = $geo->code;
        }

        $locTimezone = $geo->location['timezone'] ?? $this->displayTimezone;
        $workDate    = $serverNow->setTimezone(new DateTimeZone($locTimezone))->format('Y-m-d');

        // 3. Cegah duplikat absen masuk/pulang di tanggal kerja yang sama
        $duplicate = $this->db->table('attendances')
            ->where('employee_id', $actor->employeeId)
            ->where('work_date', $workDate)
            ->where('type', $type)
            ->whereIn('status', ['VALID', 'OFFLINE_SYNCED', 'MANUAL_CORRECTION', 'PENDING_REVIEW'])
            ->countAllResults();

        if ($duplicate > 0) {
            $label = $type === 'CHECK_IN' ? 'masuk' : 'pulang';

            return ['ok' => false, 'status_code' => 409, 'code' => 'DUPLICATE_ATTENDANCE', 'message' => "Absen {$label} hari ini sudah tercatat."];
        }

        // 4. Anomali jam perangkat
        $clientTimeDb = null;
        if (! empty($input['client_time'])) {
            try {
                $clientDt     = (new DateTimeImmutable((string) $input['client_time']))->setTimezone(new DateTimeZone('UTC'));
                $clientTimeDb = Clock::toDb($clientDt);
                $skewMax      = $this->settings->int('clock_skew_max_sec');
                if (! $offlineQueued && abs($serverNow->getTimestamp() - $clientDt->getTimestamp()) > $skewMax) {
                    $flags[] = 'CLOCK_SKEW';
                }
            } catch (\Throwable) {
                // Abaikan format client_time yang rusak; waktu server tetap sumber kebenaran.
            }
        }

        // 5. Anomali lompatan lokasi tidak wajar
        $prev = $this->db->table('attendances')
            ->select('latitude, longitude, captured_at')
            ->where('employee_id', $actor->employeeId)
            ->where('work_date', $workDate)
            ->where('latitude IS NOT NULL', null, false)
            ->orderBy('captured_at', 'DESC')
            ->limit(1)
            ->get()
            ->getRowArray();

        if ($prev !== null) {
            $prevDt     = new DateTimeImmutable($prev['captured_at'], new DateTimeZone('UTC'));
            $elapsedSec = max(1, $serverNow->getTimestamp() - $prevDt->getTimestamp());
            $distM      = Haversine::distanceMeters((float) $prev['latitude'], (float) $prev['longitude'], (float) $lat, (float) $lng);
            $speedKmh   = ($distM / 1000.0) / ($elapsedSec / 3600.0);
            if ($distM > 500 && $speedKmh > $this->settings->float('max_travel_speed_kmh')) {
                $flags[] = 'IMPOSSIBLE_TRAVEL';
            }
        }

        // 6. Pencocokan wajah & liveness
        $faceScore     = null;
        $livenessScore = isset($input['liveness_score']) && is_numeric($input['liveness_score'])
            ? round(max(0.0, min(1.0, (float) $input['liveness_score'])), 3)
            : null;
        $attempt       = max(1, (int) ($input['attempt'] ?? 1));
        $maxAttempts   = $this->settings->int('face_max_attempts');
        $needsReview   = false;

        if ($offlineQueued) {
            $flags[]     = 'OFFLINE_QUEUED';
            $needsReview = true;
        } else {
            if (! $this->face->verifyLivenessToken($actor->id, isset($input['liveness_token']) ? (string) $input['liveness_token'] : null)) {
                $flags[]     = 'LIVENESS_UNVERIFIED';
                $needsReview = true;
            }

            $descriptor = is_array($input['descriptor'] ?? null) ? $input['descriptor'] : [];
            $match      = $this->face->match($actor->employeeId, $descriptor);

            if (! $match['has_template']) {
                $flags[]     = 'NO_FACE_TEMPLATE';
                $needsReview = true;
            } else {
                $faceScore = $match['score'];
                if (! $match['matched']) {
                    if ($attempt < $maxAttempts) {
                        $left = $maxAttempts - $attempt;

                        return [
                            'ok'            => false,
                            'status_code'   => 422,
                            'code'          => 'FACE_MISMATCH',
                            'message'       => "Wajah belum cocok (skor {$faceScore}). Pastikan pencahayaan cukup lalu coba lagi ({$left} kesempatan tersisa).",
                            'attempts_left' => $left,
                        ];
                    }
                    // Percobaan ke-3 gagal → tetap diterima tetapi masuk antrean verifikasi (implementation-plan.md §2C).
                    $flags[]     = 'LOW_FACE_SCORE';
                    $needsReview = true;
                }
            }
        }

        // 7. Simpan foto bukti secara privat (writable/uploads/attendance)
        $photoRelPath = null;
        if (! empty($input['photo'])) {
            $saved = $this->savePhoto((string) $input['photo'], $actor->employeeId, $workDate);
            if ($saved['error'] !== null) {
                return ['ok' => false, 'status_code' => 422, 'code' => 'INVALID_PHOTO', 'message' => $saved['error']];
            }
            $photoRelPath = $saved['path'];
        }

        if ($flags !== []) {
            $needsReview = true;
        }

        $status = $needsReview ? 'PENDING_REVIEW' : 'VALID';

        // 8. Hitung keterlambatan / pulang cepat dari shift
        [$lateMin, $earlyMin] = $this->calculateShiftDeltas($actor->employeeId, $workDate, $type, $serverNow, $locTimezone);

        $id  = Uuid::v7();
        $row = [
            'id'                  => $id,
            'employee_id'         => $actor->employeeId,
            'work_date'           => $workDate,
            'type'                => $type,
            'captured_at'         => Clock::toDb($serverNow),
            'client_time'         => $clientTimeDb,
            'location_id'         => $geo->location['id'] ?? null,
            'latitude'            => number_format((float) $lat, 6, '.', ''),
            'longitude'           => number_format((float) $lng, 6, '.', ''),
            'gps_accuracy_m'      => round((float) $accuracy, 1),
            'distance_m'          => $geo->distanceMeters !== null ? round($geo->distanceMeters, 1) : null,
            'face_score'          => $faceScore,
            'liveness_score'      => $livenessScore,
            'photo_url'           => $photoRelPath,
            'device_id'           => $deviceId,
            'status'              => $status,
            'late_minutes'        => $lateMin,
            'early_leave_minutes' => $earlyMin,
            'flags'               => json_encode(array_values(array_unique($flags)), JSON_THROW_ON_ERROR),
            'created_at'          => Clock::toDb($serverNow),
        ];

        $this->db->table('attendances')->insert($row);
        $this->audit->log($actor->id, 'attendance.check', 'attendances', $id, null, [
            'type'       => $type,
            'status'     => $status,
            'distance_m' => $row['distance_m'],
            'flags'      => $flags,
        ]);

        $timeLabel = $serverNow->setTimezone(new DateTimeZone($locTimezone))->format('H:i');
        $typeText  = $type === 'CHECK_IN' ? 'masuk' : 'pulang';
        $message   = $status === 'PENDING_REVIEW'
            ? "Absen {$typeText} pukul {$timeLabel} tercatat dan menunggu verifikasi Atasan/Admin."
            : "Absen {$typeText} berhasil dicatat pukul {$timeLabel}." . ($lateMin > 0 ? " Terlambat {$lateMin} menit." : '');

        return [
            'ok'          => true,
            'status_code' => 201,
            'code'        => $status,
            'message'     => $message,
            'attendance'  => $row,
        ];
    }

    /**
     * @return array{0: int, 1: int} [late_minutes, early_leave_minutes]
     */
    private function calculateShiftDeltas(string $employeeId, string $workDate, string $type, DateTimeImmutable $serverNow, string $timezone): array
    {
        $sched = $this->db->table('work_schedules ws')
            ->select('s.*')
            ->join('shifts s', 's.id = ws.shift_id')
            ->where('ws.employee_id', $employeeId)
            ->where('ws.work_date', $workDate)
            ->get()
            ->getRowArray();

        if ($sched === null) {
            $defaultShiftId = (string) $this->settings->get('default_shift_id');
            $sched          = $this->db->table('shifts')->where('id', $defaultShiftId)->get()->getRowArray();
        }

        if ($sched === null) {
            return [0, 0];
        }

        $tz        = new DateTimeZone($timezone);
        $localNow  = $serverNow->setTimezone($tz);
        $startTime = new DateTimeImmutable($workDate . ' ' . $sched['start_time'], $tz);
        $endTime   = new DateTimeImmutable($workDate . ' ' . $sched['end_time'], $tz);
        if ((bool) $sched['crosses_midnight'] && $endTime <= $startTime) {
            $endTime = $endTime->modify('+1 day');
        }

        if ($type === 'CHECK_IN') {
            $tolerance = (int) $sched['late_tolerance_min'];
            $diffMin   = (int) floor(($localNow->getTimestamp() - $startTime->getTimestamp()) / 60);

            return [$diffMin > $tolerance ? $diffMin : 0, 0];
        }

        $earlyMin = (int) floor(($endTime->getTimestamp() - $localNow->getTimestamp()) / 60);

        return [0, max(0, $earlyMin)];
    }

    /**
     * Simpan foto selfie base64 data URL ke direktori privat `writable/uploads/attendance/`.
     *
     * @return array{path: ?string, error: ?string}
     */
    private function savePhoto(string $dataUrl, string $employeeId, string $workDate): array
    {
        if (! preg_match('#^data:image/(jpeg|jpg|png|webp);base64,(.+)$#i', $dataUrl, $m)) {
            return ['path' => null, 'error' => 'Format foto bukti tidak valid (harus JPEG/PNG/WebP).'];
        }

        $binary = base64_decode($m[2], true);
        if ($binary === false || strlen($binary) === 0 || strlen($binary) > self::MAX_PHOTO_BYTES) {
            return ['path' => null, 'error' => 'Ukuran foto bukti melebihi batas 2 MB atau rusak.'];
        }

        $ext    = strtolower($m[1]) === 'jpeg' ? 'jpg' : strtolower($m[1]);
        $subDir = 'attendance/' . substr($workDate, 0, 7);
        $absDir = WRITEPATH . 'uploads/' . $subDir;

        if (! is_dir($absDir) && ! mkdir($absDir, 0750, true) && ! is_dir($absDir)) {
            return ['path' => null, 'error' => 'Gagal menyiapkan folder penyimpanan foto.'];
        }

        $fileName = substr($employeeId, 0, 8) . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        file_put_contents($absDir . '/' . $fileName, $binary);

        return ['path' => $subDir . '/' . $fileName, 'error' => null];
    }
}
