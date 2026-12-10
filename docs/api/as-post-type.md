# #[AsPostType]

Register a class as a custom WordPress post type.

## Signature

```php
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsPostType
{
    public function __construct(
        public string $name,
        public ?string $singular = null,
        public ?string $plural = null,
        public bool $public = true,
        public bool $hasArchive = false,
        public bool $showInRest = true,
        public ?string $menuIcon = null,
        public array $supports = ['title', 'editor', 'thumbnail'],
        public array $taxonomies = [],
        public ?string $rewriteSlug = null,
        public bool $hierarchical = false,
        public ?int $menuPosition = null,
        public array $labels = [],
        public array|false|null $rewrite = null,
        public int $order = 0,
    ) {}
}
```

## Parameters

| Parameter      | Type                    | Default                            | Description                                        |
| -------------- | ----------------------- | ---------------------------------- | -------------------------------------------------- |
| `name`         | `string`                | required                           | Post type slug                                     |
| `singular`     | `?string`               | `null`                             | Singular label                                     |
| `plural`       | `?string`               | `null`                             | Plural label                                       |
| `public`       | `bool`                  | `true`                             | Whether publicly visible                           |
| `hasArchive`   | `bool`                  | `false`                            | Enable archive pages                               |
| `showInRest`   | `bool`                  | `true`                             | Enable REST API and Gutenberg                      |
| `menuIcon`     | `?string`               | `null`                             | Dashicon name or custom icon URL                   |
| `supports`     | `string[]`              | `['title', 'editor', 'thumbnail']` | Supported features                                 |
| `taxonomies`   | `string[]`              | `[]`                               | Associated taxonomy slugs                          |
| `rewriteSlug`  | `?string`               | `null`                             | Custom URL slug (shorthand for `rewrite`)          |
| `hierarchical` | `bool`                  | `false`                            | Whether hierarchical (like pages)                  |
| `menuPosition` | `?int`                  | `null`                             | Position in the admin menu                         |
| `labels`       | `array<string, string>` | `[]`                               | Custom labels (merged with auto-generated ones)    |
| `rewrite`      | `array\|false\|null`    | `null`                             | Full rewrite config, `false` to disable, or `null` |
| `order`        | `int`                   | `0`                                | Registration order. Lower registers first          |

## Usage

### Basic Post Type

```php
<?php

namespace App\Models;

use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Models\Post;

#[AsPostType(
    name: 'product',
    singular: 'Product',
    plural: 'Products',
)]
final class Product extends Post {}
```

### Full Configuration

```php
#[AsPostType(
    name: 'product',
    singular: 'Product',
    plural: 'Products',
    public: true,
    hasArchive: true,
    showInRest: true,
    menuIcon: 'dashicons-cart',
    supports: ['title', 'editor', 'thumbnail', 'excerpt', 'custom-fields'],
    taxonomies: ['product_category', 'product_tag'],
    rewriteSlug: 'shop',
)]
final class Product extends Post
{
    public function price(): ?float
    {
        return $this->meta('price') ? (float) $this->meta('price') : null;
    }
}
```

### With Advanced Configuration

Implement `ConfiguresPostType` for full control:

```php
<?php

namespace App\Models;

use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Contracts\ConfiguresPostType;
use Studiometa\Foehn\Models\Post;
use Studiometa\Foehn\PostTypes\PostTypeBuilder;

#[AsPostType(name: 'event', singular: 'Event', plural: 'Events')]
final class Event extends Post implements ConfiguresPostType
{
    public static function configurePostType(PostTypeBuilder $builder): PostTypeBuilder
    {
        return $builder
            ->mergeExtraArgs([
                'capability_type' => 'event',
                'map_meta_cap' => true,
            ]);
    }
}
```

## Registration order

Post types register by `order`, lower first. Post types with the same `order` register by class name. The order is the same for the post types of the project and of the packages.

WordPress shows the post types in the admin menu in the order of registration, after `menuPosition`. Two post types with the same `menuPosition`, or with no `menuPosition`, follow `order`:

```php
#[AsPostType(name: 'project', order: 1)]
final class Project extends Post {}

#[AsPostType(name: 'testimonial', order: 2)]
final class Testimonial extends Post {}
```

See [Registration order](/guide/discovery#registration-order).

## Supported Features

Available values for `supports`:

- `title` — Post title
- `editor` — Content editor
- `thumbnail` — Featured image
- `excerpt` — Excerpt field
- `author` — Author selection
- `comments` — Comments
- `trackbacks` — Trackbacks
- `revisions` — Revisions
- `custom-fields` — Custom fields
- `page-attributes` — Page attributes (order, parent)
- `post-formats` — Post formats

## Related

- [Guide: Post Types](/guide/post-types)
- [`#[AsTaxonomy]`](./as-taxonomy)
