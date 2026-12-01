<?php

declare(strict_types=1);

namespace App\Migrations;

use Studiometa\Foehn\Contracts\MigratesUp;

/**
 * A migration that `MigrateTest` copies into `theme/app/Migrations/` for its file.
 *
 * It counts its runs in an option, so the test can tell that `wp foehn migrate` ran it
 * once. A real migration is idempotent and does not count anything.
 */
final class SmokeMigration implements MigratesUp
{
    public string $name = '2026-12-01_smoke_migration';

    public function up(): void
    {
        update_option('foehn_smoke_migration_runs', (int) get_option('foehn_smoke_migration_runs', 0) + 1, false);
    }
}
