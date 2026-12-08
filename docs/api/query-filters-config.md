# QueryFiltersConfig

Configuration of the URL filters that `QueryFiltersHook` accepts: the taxonomies that are not public query vars, their operators, and the private query vars that a URL can set. Write it in `app/query-filters.config.php`. It has an effect only when `QueryFiltersHook` is in `hooks` of `FoehnConfig`.

## Signature

```php
<?php

namespace Studiometa\Foehn\Config;

final readonly class QueryFiltersConfig
{
    /**
     * @param array<string, list<'in'|'not_in'|'and'|'exists'>> $taxonomies
     * @param array<string, list<scalar>|true> $publicVars
     */
    public function __construct(
        public array $taxonomies = [],
        public array $publicVars = [],
    ) {}

    public function getQueryVars(): array;
    public function hasTaxonomy(string $taxonomy): bool;
    public function hasOperator(string $taxonomy, string $operator): bool;
    public function validatePublicVar(string $var, mixed $value): bool;
}
```

## Constructor parameters

| Parameter    | Type                                | Default | Description                                                                                                                              |
| ------------ | ----------------------------------- | ------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| `taxonomies` | `array<string, list<string>>`       | `[]`    | Taxonomy slug => allowed operators: `in` (`?genre=`), `not_in` (`?genre__not_in=`), `and` (`?genre__and=`), `exists` (`?genre__exists=`) |
| `publicVars` | `array<string, list<scalar>\|true>` | `[]`    | Private query var => the values a URL can give. `true` allows any value: use it with care                                                |

## Methods

| Method                                            | Returns        | Description                                                                                                |
| ------------------------------------------------- | -------------- | ---------------------------------------------------------------------------------------------------------- |
| `getQueryVars()`                                  | `list<string>` | Every query var to register: each taxonomy, each `<taxonomy>__<operator>` except `in`, and each public var |
| `hasTaxonomy(string $taxonomy)`                   | `bool`         | Whether the taxonomy is in `taxonomies`                                                                    |
| `hasOperator(string $taxonomy, string $operator)` | `bool`         | Whether the operator is allowed for the taxonomy                                                           |
| `validatePublicVar(string $var, mixed $value)`    | `bool`         | Whether the value is allowed for the var. Values are compared as strings                                   |

## Usage

```php
<?php
// app/query-filters.config.php

use Studiometa\Foehn\Config\QueryFiltersConfig;

return new QueryFiltersConfig(
    taxonomies: [
        'genre' => ['in', 'not_in', 'and'],
    ],
    publicVars: [
        'posts_per_page' => [12, 24, 48],
    ],
);
```

`?genre=rock,jazz&posts_per_page=24` then filters the main query. `?posts_per_page=500` is ignored.

The page cache does not read this configuration. To cache filtered pages, name the same arguments in `cacheQueryArgs` of [`PageCacheConfig`](./page-cache-config). See [Caching filtered pages](/guide/query-filters#caching-filtered-pages).

## Related

- [Guide: Query Filters](/guide/query-filters)
- [`PageCacheConfig`](./page-cache-config)
- [Guide: Configuration](/guide/configuration)
