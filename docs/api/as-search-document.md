# #[AsSearchDocument]

Make the posts of a post type searchable. The class turns one published post into the fields of a search document.

::: tip Package
This attribute comes from `studiometa/foehn-search`. Install it with `composer require studiometa/foehn-search`.
:::

## Signature

```php
<?php

namespace Studiometa\Foehn\Search\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsSearchDocument
{
    public function __construct(
        public string $postType,
    ) {}
}
```

## Parameters

| Parameter  | Type     | Default    | Description                                            |
| ---------- | -------- | ---------- | ------------------------------------------------------ |
| `postType` | `string` | _required_ | The post type whose published posts go into the index. |

## Requirements

- The class implements [`SearchDocumentInterface`](./search-document-interface). Discovery ignores a class with the attribute that does not implement it.
- One class for each post type.

## Usage

```php
<?php

namespace App\Search;

use Studiometa\Foehn\Search\Attributes\AsSearchDocument;
use Studiometa\Foehn\Search\Contracts\SearchDocumentInterface;
use Studiometa\Foehn\Search\Document;
use WP_Post;

#[AsSearchDocument(postType: 'product')]
final class ProductDocument implements SearchDocumentInterface
{
    public function toDocument(WP_Post $post): ?array
    {
        return [
            ...Document::fromPost($post),
            'reference' => (string) get_post_meta($post->ID, 'reference', true),
        ];
    }
}
```

## What it registers

When at least one class has the attribute, discovery adds:

- the hooks that index a post again when it is saved, trashed, restored, published, deleted, or when its terms change;
- the hooks of the search page: the index gives the ids of the main query on `pre_get_posts`, and WordPress does not add its own `LIKE` search.

With no class, nothing is indexed and the search page stays the search of WordPress. The `GET /wp-json/foehn-search/v1/suggestions` route of the package is a REST route of its own, registered in both cases.

Run `wp foehn-search reindex` after the first install and after a change of a document class.

## Related

- [Guide: Search](/guide/search)
- [`SearchDocumentInterface`](./search-document-interface)
- [`SearchConfig`](./search-config)
