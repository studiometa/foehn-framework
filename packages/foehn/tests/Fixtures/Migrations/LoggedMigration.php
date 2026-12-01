<?php

declare(strict_types=1);

namespace Tests\Fixtures\Migrations;

use Studiometa\Foehn\Contracts\MigratesUp;

/**
 * An interface, so discovery skips it.
 */
interface LoggedMigration extends MigratesUp {}
