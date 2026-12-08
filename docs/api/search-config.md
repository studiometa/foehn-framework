# SearchConfig

Configuration of the search index: where the indexes are stored, the fields the search reads, and the suggestions. Write it in `app/search.config.php`.

::: tip Package
This class comes from `studiometa/foehn-search`. Install it with `composer require studiometa/foehn-search`.
:::

## Signature

```php
<?php

namespace Studiometa\Foehn\Search\Config;

final readonly class SearchConfig
{
    public function __construct(
        public ?string $directory = null,
        public array $searchableAttributes = ['title', 'terms', 'excerpt', 'content'],
        public int $maxResults = 50_000,
        public int $suggestions = 5,
        public int $suggestionsMaxAge = 300,
    ) {}

    public function directory(): string {}
}
```

## Constructor parameters

| Parameter              | Type           | Default                                    | Description                                                                                                    |
| ---------------------- | -------------- | ------------------------------------------ | -------------------------------------------------------------------------------------------------------------- |
| `directory`            | `?string`      | `null`                                     | Where the indexes are stored, one directory for each language. `null` is `storage/search` in the project root. |
| `searchableAttributes` | `list<string>` | `['title', 'terms', 'excerpt', 'content']` | The document fields the search reads, the most important first. A match in an earlier field ranks higher.      |
| `maxResults`           | `int`          | `50000`                                    | The most results one search gives. Loupe is made for fewer than about 50,000 documents.                        |
| `suggestions`          | `int`          | `5`                                        | The number of suggestions that the REST endpoint gives.                                                        |
| `suggestionsMaxAge`    | `int`          | `300`                                      | The `max-age` of the `Cache-Control` header of the suggestions, in seconds.                                    |

## Methods

### `directory()`

Returns the directory of the indexes, with no trailing slash. With `directory: null`, it is two levels above `WP_CONTENT_DIR`, then `storage/search`. With the layout of the starter, `WP_CONTENT_DIR` is `<project>/web/wp-content`, so the directory is `<project>/storage/search`, outside the web root.

## Usage

```php
<?php
// app/search.config.php

use Studiometa\Foehn\Search\Config\SearchConfig;

return new SearchConfig(
    searchableAttributes: ['title', 'reference', 'terms', 'excerpt', 'content'],
);
```

A field in `searchableAttributes` must be a field of the documents. After a change, run `wp foehn-search reindex`.

The directory must be writable by PHP and must survive a deploy. On a container host, put it on a volume.

## Related

- [Guide: Search](/guide/search)
- [`#[AsSearchDocument]`](./as-search-document)
- [`SearchDocumentInterface`](./search-document-interface)
