<?php

declare(strict_types=1);

namespace Tests\Fixtures\Migrations;

/**
 * Has a name and up(), but does not implement MigratesUp, so discovery skips it.
 */
final class NotAMigration
{
    public string $name = '2026-01-02_not_a_migration';

    public function up(): void {}
}
