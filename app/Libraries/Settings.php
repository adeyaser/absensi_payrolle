<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use JsonException;

/**
 * Parameter ber-versi dari tabel `payroll_settings` (database.md §2.6).
 * Nilai diambil berdasarkan `effective_from` terbaru yang ≤ tanggal acuan. Tidak ada konstanta regulasi di kode.
 */
class Settings
{
    /** @var array<string, mixed> */
    private array $cache = [];

    public function __construct(private readonly BaseConnection $db)
    {
    }

    public function get(string $key, ?string $onDate = null): mixed
    {
        $date     = $onDate ?? Clock::now()->format('Y-m-d');
        $cacheKey = $key . '@' . $date;

        if (array_key_exists($cacheKey, $this->cache)) {
            return $this->cache[$cacheKey];
        }

        $row = $this->db->table('payroll_settings')
            ->select('value')
            ->where('key', $key)
            ->where('effective_from <=', $date)
            ->orderBy('effective_from', 'DESC')
            ->limit(1)
            ->get()
            ->getRowArray();

        if ($row === null) {
            throw new \RuntimeException("Parameter '{$key}' belum diatur di payroll_settings.");
        }

        try {
            $value = json_decode((string) $row['value'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new \RuntimeException("Parameter '{$key}' tidak berformat JSON yang valid.", 0, $e);
        }

        return $this->cache[$cacheKey] = $value;
    }

    public function float(string $key, ?string $onDate = null): float
    {
        return (float) $this->get($key, $onDate);
    }

    public function int(string $key, ?string $onDate = null): int
    {
        return (int) $this->get($key, $onDate);
    }

    /**
     * Simpan versi baru (tidak menimpa riwayat). Bila sudah ada versi pada tanggal yang sama, nilainya diganti.
     */
    public function put(string $key, mixed $value, string $effectiveFrom): void
    {
        $json = json_encode($value, JSON_THROW_ON_ERROR);

        $this->db->query(
            'INSERT INTO payroll_settings (`key`, value, effective_from) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [$key, $json, $effectiveFrom],
        );

        $this->cache = [];
    }
}
