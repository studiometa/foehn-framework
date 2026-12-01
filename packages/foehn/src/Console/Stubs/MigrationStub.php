<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Console\Stubs;

use Studiometa\Foehn\Contracts\MigratesUp;
use Tempest\Discovery\SkipDiscovery;

/**
 * DummyMigration - Runs once on each site, through `wp foehn migrate`.
 *
 * up() must be idempotent: a site built by `wp foehn seed` runs every old migration on
 * data that is already current. Find the old data before you change it, and do nothing
 * when there is none. Do not change the name after the migration ran on a site.
 */
#[SkipDiscovery]
final class MigrationStub implements MigratesUp
{
    public string $name = '0000-00-00_dummy_migration';

    public function up(): void
    {
        // For example, move an option. A second run finds no old option and changes nothing.
        $value = get_option('old_option_name', null);

        if ($value === null) {
            return;
        }

        update_option('new_option_name', $value);
        delete_option('old_option_name');
    }
}
