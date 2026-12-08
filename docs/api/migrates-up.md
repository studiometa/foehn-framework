# MigratesUp

A change to the data of a site that runs one time, in the release that ships it, through `wp foehn migrate`. There is no attribute: discovery keeps each concrete class that implements this interface. See [Migrations](/guide/migrations).

## Signature

```php
<?php

namespace Studiometa\Foehn\Contracts;

interface MigratesUp
{
    public string $name { get; }

    public function up(): void;
}
```

## Members

| Member  | Description                                                                                               |
| ------- | --------------------------------------------------------------------------------------------------------- |
| `$name` | The unique name of the migration, `Y-m-d_snake_name`. It sets the run order and is the key in the history |
| `up()`  | Change the data. A second run must change nothing                                                         |

## Rules

- `wp foehn migrate` runs each pending migration in natural order of its name. It records the name in the `foehn_migrations` option after `up()` succeeds. A migration that ran does not run again.
- The name, not the class, identifies the migration. Do not change the name of a migration that ran.
- `up()` must be idempotent. A site built from an empty database by `wp foehn seed` has the current data and no history, so it runs each old migration on that data. Find the old data before you change it, and do nothing when there is none.
- Throw an exception to stop the run. The migration is then not recorded, and the next run tries it again.

## Usage

`wp foehn make:migration rename-event-date` writes the class with the date of today:

```php
<?php

namespace App\Migrations;

use Studiometa\Foehn\Contracts\MigratesUp;

final class RenameEventDate implements MigratesUp
{
    public string $name = '2026-12-01_rename_event_date';

    public function up(): void
    {
        global $wpdb;

        $wpdb->update($wpdb->postmeta, ['meta_key' => 'start_date'], ['meta_key' => 'event_date']);
    }
}
```

## Related

- [Guide: Migrations](/guide/migrations)
- [Deploy Commands](/guide/cli-deploy#migrations)
