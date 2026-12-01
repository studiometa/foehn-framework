<?php

declare(strict_types=1);

namespace Tests\Fixtures\Migrations;

use Studiometa\Foehn\Contracts\MigratesUp;

/**
 * Named without a zero before its day, so natural order puts it before the 10th and
 * byte order would not.
 */
final class RenameColourMeta implements MigratesUp
{
    public string $name = '2026-11-2_rename_colour_meta';

    public function up(): void
    {
        wp_stub_record('migration_up', ['name' => $this->name]);
    }
}
