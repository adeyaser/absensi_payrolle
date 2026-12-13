<?php

declare(strict_types=1);

namespace App\Database\MySQLiUtc;

use CodeIgniter\Database\MySQLi\Forge as BaseForge;

/**
 * Lihat Connection: driver MySQLi yang memaksa sesi UTC.
 */
class Forge extends BaseForge
{
}
