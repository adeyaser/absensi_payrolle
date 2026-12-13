<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\AuditLogger;
use App\Libraries\Clock;
use App\Libraries\FieldCrypto;
use App\Libraries\Settings;
use App\Libraries\Uuid;
use CodeIgniter\Database\BaseConnection;

/**
 * Enrollment wajah (UU PDP consent + embedding terenkripsi AES) & pencocokan di server.
 *
 * Catatan (tahap awal): ekstraksi vektor 128-d dilakukan di browser dengan face-api.js,
 * lalu vektor disimpan terenkripsi dan dicocokkan di server. Layanan InsightFace (FastAPI) menyusul.
 */
class FaceService
{
    public const DESCRIPTOR_LENGTH = 128;
    public const CHALLENGES        = ['BLINK', 'TURN_LEFT', 'TURN_RIGHT'];

    public function __construct(
        private readonly BaseConnection $db,
        private readonly FieldCrypto $crypto,
        private readonly Settings $settings,
        private readonly AuditLogger $audit,
    ) {
    }

    public function hasActiveTemplate(string $employeeId): bool
    {
        return $this->db->table('face_templates')
            ->where('employee_id', $employeeId)
            ->where('is_active', 1)
            ->where('deleted_at IS NULL', null, false)
            ->countAllResults() > 0;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function activeTemplateMeta(string $employeeId): ?array
    {
        return $this->db->table('face_templates')
            ->select('id, model_version, consent_at, consent_text_version, quality_score, created_at')
            ->where('employee_id', $employeeId)
            ->where('is_active', 1)
            ->where('deleted_at IS NULL', null, false)
            ->orderBy('created_at', 'DESC')
            ->limit(1)
            ->get()
            ->getRowArray();
    }

    /**
     * Simpan 3 sudut embedding terenkripsi setelah persetujuan eksplisit UU PDP.
     *
     * @param list<list<float>> $descriptors
     *
     * @return array{ok: bool, id?: string, error?: string}
     */
    public function enroll(string $actorUserId, string $employeeId, array $descriptors, bool $consentAccepted, ?float $qualityScore = null): array
    {
        if (! $consentAccepted) {
            return ['ok' => false, 'error' => 'Persetujuan pemrosesan data biometrik (UU PDP) wajib disetujui sebelum mendaftarkan wajah.'];
        }

        if (count($descriptors) < 1 || count($descriptors) > 5) {
            return ['ok' => false, 'error' => 'Diperlukan minimal 1 dan maksimal 5 sampel sudut wajah.'];
        }

        $normalized = [];
        foreach ($descriptors as $idx => $vec) {
            $parsed = self::normalizeDescriptor($vec);
            if ($parsed === null) {
                return ['ok' => false, 'error' => 'Sampel wajah #' . ($idx + 1) . ' tidak valid (harus 128 angka).'];
            }
            $normalized[] = $parsed;
        }

        // Kemas float32 biner agar ukuran terenkripsi + base64 ~2,1 KB (aman di VARBINARY(4096)).
        $flat    = [];
        foreach ($normalized as $vec) {
            foreach ($vec as $v) {
                $flat[] = $v;
            }
        }
        $payload = 'F32:' . pack('f*', ...$flat);
        $cipher  = $this->crypto->encrypt($payload);
        if ($cipher === null) {
            return ['ok' => false, 'error' => 'Gagal mengenkripsi template wajah.'];
        }

        $now            = Clock::nowDb();
        $id             = Uuid::v4();
        $modelVersion   = (string) $this->settings->get('face_model_version');
        $consentVersion = (string) $this->settings->get('consent_text_version');

        $this->db->transStart();
        $this->db->table('face_templates')
            ->where('employee_id', $employeeId)
            ->where('is_active', 1)
            ->update(['is_active' => 0]);

        $this->db->table('face_templates')->insert([
            'id'                   => $id,
            'employee_id'          => $employeeId,
            'embedding_enc'        => $cipher,
            'model_version'        => $modelVersion,
            'consent_at'           => $now,
            'consent_text_version' => $consentVersion,
            'quality_score'        => $qualityScore === null ? null : round(max(0.0, min(1.0, $qualityScore)), 3),
            'is_active'            => 1,
            'created_at'           => $now,
        ]);

        $this->audit->log($actorUserId, 'face.enroll', 'face_templates', $id, null, [
            'employee_id'          => $employeeId,
            'model_version'        => $modelVersion,
            'consent_text_version' => $consentVersion,
            'sample_count'         => count($normalized),
        ]);
        $this->db->transComplete();

        return $this->db->transStatus()
            ? ['ok' => true, 'id' => $id]
            : ['ok' => false, 'error' => 'Gagal menyimpan data wajah.'];
    }

    /**
     * Hapus template wajah (hak subjek data UU PDP — database.md §6).
     */
    public function revoke(string $actorUserId, string $employeeId): void
    {
        $now = Clock::nowDb();
        $this->db->table('face_templates')
            ->where('employee_id', $employeeId)
            ->where('deleted_at IS NULL', null, false)
            ->update(['is_active' => 0, 'deleted_at' => $now]);

        $this->audit->log($actorUserId, 'face.revoke', 'face_templates', $employeeId, null, ['deleted_at' => $now]);
    }

    /**
     * Cocokkan descriptor yang dikirim dengan template terenkripsi karyawan di server.
     *
     * @param list<float> $candidate
     *
     * @return array{has_template: bool, score: ?float, threshold: float, matched: bool}
     */
    public function match(string $employeeId, array $candidate): array
    {
        $threshold = $this->settings->float('face_threshold');
        $vec       = self::normalizeDescriptor($candidate);

        $row = $this->db->table('face_templates')
            ->select('embedding_enc')
            ->where('employee_id', $employeeId)
            ->where('is_active', 1)
            ->where('deleted_at IS NULL', null, false)
            ->orderBy('created_at', 'DESC')
            ->limit(1)
            ->get()
            ->getRowArray();

        if ($row === null) {
            return ['has_template' => false, 'score' => null, 'threshold' => $threshold, 'matched' => false];
        }

        if ($vec === null) {
            return ['has_template' => true, 'score' => 0.0, 'threshold' => $threshold, 'matched' => false];
        }

        $plain = $this->crypto->decrypt($row['embedding_enc']);
        if ($plain === null) {
            return ['has_template' => true, 'score' => 0.0, 'threshold' => $threshold, 'matched' => false];
        }

        $templates = self::unpackTemplates($plain);
        if ($templates === []) {
            return ['has_template' => true, 'score' => 0.0, 'threshold' => $threshold, 'matched' => false];
        }

        $bestScore = 0.0;
        foreach ($templates as $tpl) {
            if (! is_array($tpl) || count($tpl) !== self::DESCRIPTOR_LENGTH) {
                continue;
            }
            $score = self::similarityScore($vec, $tpl);
            if ($score > $bestScore) {
                $bestScore = $score;
            }
        }

        $rounded = round($bestScore, 3);

        return [
            'has_template' => true,
            'score'        => $rounded,
            'threshold'    => $threshold,
            'matched'      => $rounded >= $threshold,
        ];
    }

    /**
     * Buat tantangan liveness acak bertoken (anti-replay) — implementation-plan.md §2B.
     *
     * @return array{challenge: string, label: string, token: string, expires_at: int}
     */
    public function issueLivenessChallenge(string $userId): array
    {
        $challenge = self::CHALLENGES[random_int(0, count(self::CHALLENGES) - 1)];
        $ttl       = $this->settings->int('liveness_challenge_ttl_sec');
        $expiresAt = Clock::now()->getTimestamp() + $ttl;
        $nonce     = bin2hex(random_bytes(8));

        $payload = json_encode(['u' => $userId, 'c' => $challenge, 'e' => $expiresAt, 'n' => $nonce], JSON_THROW_ON_ERROR);
        $sig     = hash_hmac('sha256', $payload, $this->hmacKey());
        $token   = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=') . '.' . $sig;

        $labels = [
            'BLINK'      => 'Kedipkan mata Anda satu kali',
            'TURN_LEFT'  => 'Tengok sedikit ke kiri lalu hadap depan',
            'TURN_RIGHT' => 'Tengok sedikit ke kanan lalu hadap depan',
        ];

        return [
            'challenge'  => $challenge,
            'label'      => $labels[$challenge],
            'token'      => $token,
            'expires_at' => $expiresAt,
        ];
    }

    public function verifyLivenessToken(string $userId, ?string $token): bool
    {
        if ($token === null || ! str_contains($token, '.')) {
            return false;
        }

        [$b64, $sig] = explode('.', $token, 2);
        $payload     = base64_decode(strtr($b64, '-_', '+/'), true);
        if ($payload === false) {
            return false;
        }

        $expected = hash_hmac('sha256', $payload, $this->hmacKey());
        if (! hash_equals($expected, $sig)) {
            return false;
        }

        $data = json_decode($payload, true);
        if (! is_array($data)) {
            return false;
        }

        return ($data['u'] ?? null) === $userId
            && in_array($data['c'] ?? '', self::CHALLENGES, true)
            && (int) ($data['e'] ?? 0) >= Clock::now()->getTimestamp();
    }

    /**
     * Skor kemiripan = max(0, 1 − jarak Euclidean).
     *
     * @param list<float> $a
     * @param list<float> $b
     */
    public static function similarityScore(array $a, array $b): float
    {
        $sum = 0.0;
        for ($i = 0; $i < self::DESCRIPTOR_LENGTH; $i++) {
            $diff = $a[$i] - (float) $b[$i];
            $sum += $diff * $diff;
        }

        return max(0.0, 1.0 - sqrt($sum));
    }

    /**
     * @param mixed $vec
     *
     * @return list<float>|null
     */
    public static function normalizeDescriptor(mixed $vec): ?array
    {
        if (! is_array($vec) || count($vec) !== self::DESCRIPTOR_LENGTH) {
            return null;
        }

        $out = [];
        foreach ($vec as $v) {
            if (! is_numeric($v) || ! is_finite((float) $v)) {
                return null;
            }
            $out[] = (float) $v;
        }

        return $out;
    }

    /**
     * @return list<list<float>>
     */
    private static function unpackTemplates(string $plain): array
    {
        if (str_starts_with($plain, 'F32:')) {
            $unpacked = unpack('f*', substr($plain, 4));
            if ($unpacked === false) {
                return [];
            }
            $values = array_values($unpacked);
            $chunks = array_chunk($values, self::DESCRIPTOR_LENGTH);

            return array_values(array_filter($chunks, static fn ($c) => count($c) === self::DESCRIPTOR_LENGTH));
        }

        $decoded = json_decode($plain, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function hmacKey(): string
    {
        $key = (string) config('Encryption')->key;

        return $key !== '' ? $key : 'absensi-dev-fallback-key';
    }
}
