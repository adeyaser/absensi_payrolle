<?php

declare(strict_types=1);

namespace App\Database\MySQLiUtc;

use CodeIgniter\Database\MySQLi\Result as BaseResult;

/**
 * Lihat Connection: driver MySQLi yang memaksa sesi UTC.
 */
class Result extends BaseResult
{
}
