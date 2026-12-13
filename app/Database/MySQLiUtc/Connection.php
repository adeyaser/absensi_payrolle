<?php

declare(strict_types=1);

namespace App\Database\MySQLiUtc;

use CodeIgniter\Database\MySQLi\Connection as BaseConnection;

/**
 * Driver MySQLi yang menyetel zona waktu sesi ke UTC (database.md §0).
 * Semua DATETIME disimpan UTC; konversi ke WIB/WITA/WIT hanya di aplikasi.
 */
class Connection extends BaseConnection
{
    public function connect(bool $persistent = false)
    {
        $connection = parent::connect($persistent);

        if ($connection instanceof \mysqli) {
            $connection->query("SET time_zone = '+00:00'");
        }

        return $connection;
    }
}
