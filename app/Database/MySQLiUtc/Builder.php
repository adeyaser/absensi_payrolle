<?php

declare(strict_types=1);

namespace App\Database\MySQLiUtc;

use CodeIgniter\Database\MySQLi\Builder as BaseBuilder;

/**
 * Lihat Connection: driver MySQLi yang memaksa sesi UTC.
 */
class Builder extends BaseBuilder
{
}
