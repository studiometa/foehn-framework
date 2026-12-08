# DatabaseExportConfig

Configuration of `wp foehn db:export` for the tables that Føhn has no rule for. Write it in `app/db-export.config.php`.

## Signature

```php
<?php

namespace Studiometa\Foehn\Config;

use Studiometa\Foehn\DatabaseExport\Anonymizer;

final readonly class DatabaseExportConfig
{
    public function __construct(
        public string $window = '-2 months',
        /** @var list<string> */
        public array $safeTables = [],
        /** @var list<string> */
        public array $structureOnlyTables = [],
        /** @var array<string, array<string, Anonymizer>> */
        public array $columns = [],
        /** @var list<string> */
        public array $allowedEmailDomains = [],
    ) {}

    public function from(?string $from = null, ?DateTimeImmutable $now = null): string;
    public function allowsEmail(?string $email): bool;
}
```

## Constructor parameters

Table names are given without the table prefix. A trailing `*` matches every table whose name starts with the rest.

| Parameter             | Type                                       | Default       | Description                                                                                                                                                              |
| --------------------- | ------------------------------------------ | ------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `window`              | `string`                                   | `'-2 months'` | How far back revisions and orders go, as a relative date that `strtotime()` reads. `--from` replaces it for one export.                                                  |
| `safeTables`          | `list<string>`                             | `[]`          | Tables exported with all their rows. A built-in rule on the same table still applies: declaring `users` safe does not stop its anonymization.                            |
| `structureOnlyTables` | `list<string>`                             | `[]`          | Tables exported without rows. This wins over every other rule, the built-in ones included.                                                                               |
| `columns`             | `array<string, array<string, Anonymizer>>` | `[]`          | Columns to replace, by table. The table is exported with its rows. Added to the built-in rule when there is one.                                                         |
| `allowedEmailDomains` | `list<string>`                             | `[]`          | Exact domains, case-insensitive. A user, a comment or an order whose email has one of these domains keeps its email, login and name. Its password hash is still removed. |

A project config can make a rule stricter, never weaker.

## Methods

| Method                                                       | Returns  | Description                                                                                                                                                                           |
| ------------------------------------------------------------ | -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `from(?string $from = null, ?DateTimeImmutable $now = null)` | `string` | The start of the window, as `Y-m-d H:i:s` in UTC. A date with a year is absolute, any other value is relative to now. Throws `InvalidArgumentException` when the date cannot be read. |
| `allowsEmail(?string $email)`                                | `bool`   | Whether the email has one of the `allowedEmailDomains`.                                                                                                                               |

## Anonymizers

`Studiometa\Foehn\DatabaseExport\Anonymizer` is an enum, so the config file stays plain data:

| Case                   | Writes                         |
| ---------------------- | ------------------------------ |
| `Anonymizer::Email`    | `user-<token>@example.invalid` |
| `Anonymizer::Username` | `user-<token>`                 |
| `Anonymizer::Name`     | `User <token>`                 |
| `Anonymizer::Ip`       | `192.0.2.1`                    |
| `Anonymizer::Empty`    | An empty string                |

## Usage

```php
<?php
// app/db-export.config.php

use Studiometa\Foehn\Config\DatabaseExportConfig;
use Studiometa\Foehn\DatabaseExport\Anonymizer;

return new DatabaseExportConfig(
    safeTables: ['store_locations'],
    structureOnlyTables: ['newsletter_subscribers'],
    columns: [
        'event_registrations' => [
            'email' => Anonymizer::Email,
            'phone' => Anonymizer::Empty,
        ],
    ],
    allowedEmailDomains: ['example.com'],
);
```

## Related

- [Guide: Database Export](/guide/database-export)
- [Deploy Commands: Database Export](/guide/cli-deploy#database-export)
- [Guide: Configuration](/guide/configuration)
