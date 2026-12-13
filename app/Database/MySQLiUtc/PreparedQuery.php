<?php

declare(strict_types=1);

namespace App\Database\MySQLiUtc;

use CodeIgniter\Database\MySQLi\PreparedQuery as BasePreparedQuery;

/**
 * Lihat Connection: driver MySQLi yang memaksa sesi UTC.
 */
class PreparedQuery extends BasePreparedQuery
{
}
