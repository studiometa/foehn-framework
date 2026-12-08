# SearchDocumentInterface

Turns one published post into the fields that the search index stores. A class that implements it has [`#[AsSearchDocument]`](./as-search-document).

::: tip Package
This interface comes from `studiometa/foehn-search`. Install it with `composer require studiometa/foehn-search`.
:::

## Signature

```php
<?php

namespace Studiometa\Foehn\Search\Contracts;

use WP_Post;

interface SearchDocumentInterface
{
    /**
     * @return array<string, string|int|float|bool|list<string>>|null
     */
    public function toDocument(WP_Post $post): ?array;
}
```

## Methods

### `toDocument()`

Returns the fields of the document, or `null` to keep the post out of the index.

- The index sets `id` and `post_type` itself.
- A value is a string, an integer, a float, a boolean or a list of strings.
- The search reads only the fields in `searchableAttributes` of [`SearchConfig`](./search-config): `title`, `terms`, `excerpt` and `content` by default.
- The index calls the method only for a published post with no password. Another post is never in the index.

## `Document::fromPost()`

`Studiometa\Foehn\Search\Document::fromPost(WP_Post $post)` gives the default fields:

| Field     | Value                                                                                        |
| --------- | -------------------------------------------------------------------------------------------- |
| `title`   | The title, as plain text.                                                                    |
| `excerpt` | The excerpt, as plain text.                                                                  |
| `content` | The content without shortcodes, as plain text.                                               |
| `terms`   | The names of the terms of the public taxonomies of the post. Not the `language` of Polylang. |
| `date`    | The publication date, as a timestamp.                                                        |

`Document::plainText(string $html)` removes the tags, the block comments, the entities and the repeated white space. Use it for a field of your own that holds HTML.

## Usage

```php
<?php

namespace App\Search;

use Studiometa\Foehn\Search\Attributes\AsSearchDocument;
use Studiometa\Foehn\Search\Contracts\SearchDocumentInterface;
use Studiometa\Foehn\Search\Document;
use WP_Post;

#[AsSearchDocument(postType: 'event')]
final class EventDocument implements SearchDocumentInterface
{
    public function toDocument(WP_Post $post): ?array
    {
        if (get_post_meta($post->ID, 'private', true) === '1') {
            return null;
        }

        return [
            ...Document::fromPost($post),
            'venue' => Document::plainText((string) get_post_meta($post->ID, 'venue', true)),
        ];
    }
}
```

Add `venue` to `searchableAttributes`, then run `wp foehn-search reindex`.

## Related

- [Guide: Search](/guide/search)
- [`#[AsSearchDocument]`](./as-search-document)
- [`SearchConfig`](./search-config)
