<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Contracts;

/**
 * A change that runs once per site, in the release that ships it, through `wp foehn migrate`.
 *
 * Use a migration for a change to the data of a site that a release needs: rename a meta
 * key, move an option, build an index again after a new feature. `wp foehn migrate` runs
 * each pending migration in natural order of its name, and records the name in the
 * `foehn_migrations` option after `up()` succeeds. A migration that ran does not run again.
 *
 * The name is `Y-m-d_snake_name`, with the date of the day you write the migration:
 * `2026-12-01_rename_event_date_meta`. The name, not the class, identifies the
 * migration in the history, so do not change the name of a migration that ran.
 *
 * `up()` must be idempotent, as a seeder must be. A site built from an empty database
 * by `wp foehn seed` has the current data but no history, so it runs every old
 * migration on that data. Find the old data before you change it, and do nothing when
 * there is none. Throw an exception to stop the run: the migration is then not
 * recorded, and the next run tries it again.
 *
 * There is no attribute. A migration registers nothing with WordPress, so the interface
 * is all it has to declare. Discovery keeps every concrete class that implements it.
 *
 * The shape follows `MigratesUp` of `tempest/database`: a name and `up()`.
 * Føhn does not use that package, because its migrations are SQL schema changes for
 * its own ORM, and these are WordPress calls.
 */
interface MigratesUp
{
    /**
     * The unique name of the migration, `Y-m-d_snake_name`. The run order and the key in the history.
     */
    public string $name { get; }

    /**
     * Change the data. Idempotent: a second run changes nothing.
     */
    public function up(): void;
}
