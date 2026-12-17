# Migrations

A migration is a class that changes the data of a site once, in the release that needs the change: rename a meta key, move an option, build an index again after a new feature. `wp foehn migrate` runs the migrations that have not run on the site, in the release step of each deploy.

A migration is for the data that a site already has. Sample content, menus and the options a new site needs go in a [seeder](/guide/seeders), which builds a site from an empty database.

## Create a migration

```bash
wp foehn make:migration rename-event-date --dry-run --format=json
wp foehn make:migration rename-event-date
wp foehn discovery:clear
```

The command writes `app/Migrations/RenameEventDate.php`. The name of the migration is the date of today and the snake case of the name you give: `2026-12-01_rename_event_date`. Edit `up()` to make the change, for example:

```php
<?php

declare(strict_types=1);

namespace App\Migrations;

use Studiometa\Foehn\Contracts\MigratesUp;

final class RenameEventDate implements MigratesUp
{
    public string $name = '2026-12-01_rename_event_date';

    public function up(): void
    {
        // The posts that still have the old key. A second run finds none.
        $ids = get_posts([
            'post_type' => 'event',
            'post_status' => 'any',
            'meta_key' => 'date',
            'fields' => 'ids',
            'posts_per_page' => -1,
        ]);

        foreach ($ids as $id) {
            update_post_meta($id, 'starts_at', get_post_meta($id, 'date', true));
            delete_post_meta($id, 'date');
        }
    }
}
```

A migration implements `MigratesUp`: a `$name` property and `up()`. Discovery keeps every concrete class that implements the interface. A migration registers nothing with WordPress: it runs only when `wp foehn migrate` runs it. It is built through the container, so its constructor can ask for a service.

The name is `Y-m-d_snake_name`. Migrations run in natural order of the name (`strnatcmp()`), so the date gives the order. The history records the name, not the class: you can rename or move the class, but do not change the name of a migration that ran on a site. Two migrations with the same name stop `wp foehn migrate` before anything runs. `wp foehn inspect problems` reports them.

## Run the migrations

```bash
wp foehn migrate                # the pending migrations, in order
wp foehn migrate --dry-run      # list the pending migrations, and run nothing
wp foehn migrate:status         # each migration, run (with the time) or pending
wp foehn inspect migrations     # the same, for a program or a coding agent
```

`wp foehn migrate` runs each pending migration and logs its name. After `up()` succeeds, it records the name and the time in UTC in the `foehn_migrations` option, which is not autoloaded. A migration that is recorded does not run again.

The command stops with exit status 1 at the first migration that throws an exception, and prints its name, its class and the message. That migration is not recorded, and the migrations after it do not run: the next run starts again from it. Throw an exception when a migration cannot do its work.

`migrate:status` also lists, as `missing`, each name in the history that no class has now, for example a migration that was deleted after it ran. This is information only.

In production, `wp foehn migrate` runs only with `--force` or `--dry-run`: it changes the data that visitors see. See [Production Environment](/guide/cli-commands#production-environment).

### The lock

A lock stops a second `wp foehn migrate` while one runs, for example when two deploys start at the same time. The lock is the `foehn_migrate_lock` option. Its value is a token: the time the run took it and a random part. The second run stops with exit status 1. The run releases the lock when it ends, also when a migration fails.

A lock older than one hour is stale: the run that took it was stopped before it could release it, or is too slow. The next run takes it over. A run releases the lock only when the option still holds its own token, so a slow run does not release the lock of the run that took it over. To remove a lock by hand, run `wp option delete foehn_migrate_lock`.

The lock is written with SQL (`INSERT IGNORE`), not with `add_option()`. `add_option()` reads the option first, then writes it, so two runs that read at the same time both get the lock.

## Idempotency

A migration must be idempotent, as a seeder must be: a second run changes nothing.

A site built from an empty database by `wp foehn seed` has the current data but no history. Its first `wp foehn migrate` runs every migration of the project on that data. So find the old data before you change it, and do nothing when there is none: the posts that still have the old meta key, the old option.

## In the release step

Run the migrations after the new code is on the server, before the site serves the release:

```bash
wp foehn migrate --force
wp foehn cache:warm --sync
wp foehn verify --profile=production
```

[`wp foehn deploy`](/guide/cli-deploy#the-deploy-command) runs these steps in this order, with the other Føhn steps of a deploy.

`wp foehn verify --profile=production` fails its `migrations-pending` check while a migration has not run. See [Verification](/guide/verification#what-the-production-profile-checks).

The [runtime image](/guide/docker-image) does not run migrations when a container starts. A host can start several containers of one release, and each one would run them. A failed migration would also stop the container from starting, and the deploy would then stop with a site in the state the migration left. The release step runs once, and its failure fails the deploy. The [demo](/guide/demo) runs `wp foehn deploy`, and so `migrate --force`, in its Forge deploy script, `config/forge/deploy.sh`, after the install.

## Design

The shape follows `MigratesUp` of `tempest/database`: a name with the date first, `up()`, and the natural order of the names. Føhn does not use `tempest/database`. Its migrations are SQL statements that change a schema, for the Tempest ORM. A WordPress site has the schema of WordPress, and its changes are WordPress calls: `update_post_meta()`, `update_option()`, `wp_set_object_terms()`.

- **No `down()`.** A migration goes forward only. To undo a change, write a new migration. A `down()` that is never run is never tested, and a database backup is the way back from a release.
- **No hash check.** The history does not keep a hash of the class, so a change to a migration that ran does not stop the run. A migration can be fixed after it ran, for the sites that have not run it yet.
- **No attribute.** A migration registers nothing with WordPress, so there is nothing to configure: the interface is all it declares. Seeders have `#[AsSeeder]` because they have an order and a description.
- **No run at boot.** See [In the release step](#in-the-release-step).

## The demo

The [demo](/guide/demo) has three migrations.

`Demo\Migrations\AddFrenchTranslation` (`2026-12-01_add_french_translation`) brings a site seeded by an earlier release to the French translation of the demo:

1. It activates Polylang, if it is not active.
2. It runs every seeder again, in the order of `wp foehn seed`. It gets them from `SeederCatalog` and builds each one through the container. The seeders find their content by slug or by meta, so they update the English content and add the French content and menus.
3. It deletes the `rewrite_rules` option. Polylang reads the post types it translates at `init`, before the seeders changed that list, so rules built in the same process have no `/fr/` for a single project. WordPress builds the rules again on the next request.

`Demo\Migrations\MeasurePlaceholderColors` (`2026-12-02_measure_placeholder_colors`) dispatches one [job](/guide/jobs) for each image that has no placeholder color yet. A hook measures the color of each new upload, but it does not see the images uploaded before it existed. The jobs then run on the next cron passes, so the deploy does not wait for them. A second run finds every color measured, and dispatches nothing.

`Demo\Migrations\AddGermanLanguage` (`2026-12-16_add_german_language`) adds German to a site that has English and French. German is a [machine translation](/guide/translate), so the migration only adds the language, with `LanguageSeeder::addLanguages()`, and deletes the `rewrite_rules` option for the rules of `/de/`. It changes no content, and a second run changes nothing. `wp foehn-translate run` writes the German content after it: the deploy script runs it.

The demo site was seeded once. It gets the content of a new release through the migrations of the deploy.

## See Also

- [Seeders](/guide/seeders)
- [CLI Commands](/guide/cli-deploy#migrations)
- [Verification](/guide/verification)
