<?php

declare(strict_types=1);

namespace Tests\Fixtures\Migrations;

use Studiometa\Foehn\Contracts\MigratesUp;

/**
 * Abstract, so discovery skips it.
 */
abstract class BaseMigration implements MigratesUp
{
    public string $name = '2026-01-01_base';
}
