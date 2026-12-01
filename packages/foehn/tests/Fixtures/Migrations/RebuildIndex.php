<?php

declare(strict_types=1);

namespace Tests\Fixtures\Migrations;

use RuntimeException;
use Studiometa\Foehn\Contracts\MigratesUp;

/**
 * Throws the message in `$GLOBALS['migration_failure']` when a test sets one.
 */
final class RebuildIndex implements MigratesUp
{
    public string $name = '2026-11-20_rebuild_index';

    public function up(): void
    {
        $failure = $GLOBALS['migration_failure'] ?? null;

        if (is_string($failure)) {
            throw new RuntimeException($failure);
        }

        wp_stub_record('migration_up', ['name' => $this->name]);
    }
}
