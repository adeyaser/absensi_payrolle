<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\AuditLogger;
use App\Libraries\Clock;
use App\Libraries\Settings;
use CodeIgniter\Database\BaseConnection;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Login dengan argon2id, lockout setelah N kali gagal, dan pencatatan audit.
 */
class AuthService
{
    /** Hash dummy untuk menyamakan waktu respons saat username tidak ditemukan (mencegah enumerasi). */
    private const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$ZHVtbXlzYWx0ZHVtbXk$3h3Jg6dXr2kq1+0Kq7bq1h6m2Jm9u7l8V0s1Zl3oA2c';

    public function __construct(
        private readonly BaseConnection $db,
        private readonly Settings $settings,
        private readonly AuditLogger $audit,
        private readonly string $displayTimezone,
    ) {
    }

    /**
     * @return array{ok: bool, message: string, user?: array<string, mixed>}
     */
    public function attempt(string $identity, string $password): array
    {
        $identity = trim($identity);
        $user     = $this->db->table('users')
            ->groupStart()->where('username', $identity)->orWhere('email', $identity)->groupEnd()
            ->get()->getRowArray();

        $generic = 'Username atau password salah.';

        if ($user === null) {
            password_verify($password, self::DUMMY_HASH);

            return ['ok' => false, 'message' => $generic];
        }

        $now = Clock::now();

        if ($user['locked_until'] !== null && new DateTimeImmutable($user['locked_until'], new DateTimeZone('UTC')) > $now) {
            $until = (new DateTimeImmutable($user['locked_until'], new DateTimeZone('UTC')))
                ->setTimezone(new DateTimeZone($this->displayTimezone))->format('H:i');

            return ['ok' => false, 'message' => "Akun dikunci sementara sampai pukul {$until} karena terlalu banyak percobaan gagal. Coba lagi setelahnya atau hubungi Admin."];
        }

        if (! password_verify($password, $user['password_hash'])) {
            $this->registerFailure($user, $now);

            return ['ok' => false, 'message' => $generic];
        }

        if (! (bool) $user['is_active']) {
            return ['ok' => false, 'message' => 'Akun Anda nonaktif. Hubungi Admin untuk mengaktifkan kembali.'];
        }

        $update = [
            'failed_login_count' => 0,
            'locked_until'       => null,
            'last_login_at'      => Clock::toDb($now),
        ];

        if (password_needs_rehash($user['password_hash'], PASSWORD_ARGON2ID)) {
            $update['password_hash'] = password_hash($password, PASSWORD_ARGON2ID);
        }

        $this->db->table('users')->where('id', $user['id'])->update($update);
        $this->audit->log($user['id'], 'auth.login', 'users', $user['id']);

        return ['ok' => true, 'message' => 'Berhasil masuk.', 'user' => $user];
    }

    /**
     * @param array<string, mixed> $user
     */
    private function registerFailure(array $user, DateTimeImmutable $now): void
    {
        $maxAttempts = $this->settings->int('login_max_attempts');
        $lockMinutes = $this->settings->int('login_lockout_minutes');
        $failures    = (int) $user['failed_login_count'] + 1;

        if ($failures >= $maxAttempts) {
            $lockedUntil = $now->add(new DateInterval('PT' . $lockMinutes . 'M'));
            $this->db->table('users')->where('id', $user['id'])->update([
                'failed_login_count' => 0,
                'locked_until'       => Clock::toDb($lockedUntil),
            ]);
            $this->audit->log(null, 'auth.lockout', 'users', $user['id'], null, ['minutes' => $lockMinutes]);

            return;
        }

        $this->db->table('users')->where('id', $user['id'])->update(['failed_login_count' => $failures]);
    }

    /**
     * Aturan password: min. 8 karakter, mengandung huruf dan angka.
     */
    public static function passwordPolicyError(string $password): ?string
    {
        if (mb_strlen($password) < 8) {
            return 'Password minimal 8 karakter.';
        }

        if (! preg_match('/[A-Za-z]/', $password) || ! preg_match('/\d/', $password)) {
            return 'Password harus mengandung huruf dan angka.';
        }

        return null;
    }

    public function changePassword(string $userId, string $current, string $new): ?string
    {
        $user = $this->db->table('users')->where('id', $userId)->get()->getRowArray();

        if ($user === null || ! password_verify($current, $user['password_hash'])) {
            return 'Password saat ini tidak sesuai.';
        }

        if (password_verify($new, $user['password_hash'])) {
            return 'Password baru harus berbeda dari password saat ini.';
        }

        $policy = self::passwordPolicyError($new);

        if ($policy !== null) {
            return $policy;
        }

        $this->db->table('users')->where('id', $userId)->update([
            'password_hash'        => password_hash($new, PASSWORD_ARGON2ID),
            'must_change_password' => 0,
        ]);
        $this->audit->log($userId, 'auth.password_change', 'users', $userId);

        return null;
    }
}
