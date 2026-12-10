# #[AsAdminFilter]

Adds a dropdown above the admin list of a post type (`edit.php`), beside the "Filter" button. The selected value filters the list by a meta key or through a method. See [Admin list columns and filters](/guide/post-types#admin-list-columns-and-filters).

The attribute is repeatable and goes on the model of the post type, as [`#[AsAdminColumn]`](./as-admin-column) does.

## Signature

```php
<?php

namespace Studiometa\Foehn\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class AsAdminFilter
{
    public function __construct(
        public string $key,
        public string $label,
        public array $options,
        public ?string $meta = null,
        public ?string $query = null,
        public ?string $postType = null,
    ) {}
}
```

## Parameters

| Parameter  | Type      | Default  | Description                                                                                                     |
| ---------- | --------- | -------- | --------------------------------------------------------------------------------------------------------------- |
| `key`      | `string`  | required | The name of the dropdown, and of the URL parameter that holds the selected value                                |
| `label`    | `string`  | required | The first option, which shows all the posts: "All colors"                                                       |
| `options`  | `array`   | required | The values of the dropdown, as value => label. Must survive `var_export()`: a literal array or a class constant |
| `meta`     | `?string` | `null`   | The meta key whose value must be the selected value                                                             |
| `query`    | `?string` | `null`   | The name of a **public static** method, `(WP_Query $query, string $value): void`, that filters the list         |
| `postType` | `?string` | inferred | The post type of the list. Inferred from `#[AsPostType]` or `#[AsTimberModel]` on the same class                |

## Usage

```php
use Studiometa\Foehn\Attributes\AsAdminFilter;
use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Models\Post;
use WP_Query;

#[AsPostType(name: 'product', singular: 'Product', plural: 'Products')]
#[AsAdminFilter(key: 'color', label: 'All colors', options: self::COLORS, meta: 'color')]
#[AsAdminFilter(key: 'stock', label: 'All stock', options: ['out' => 'Out of stock'], query: 'filterStock')]
final class Product extends Post
{
    public const array COLORS = ['red' => 'Red', 'blue' => 'Blue'];

    public static function filterStock(WP_Query $query, string $value): void
    {
        $metaQuery = $query->get('meta_query');
        $metaQuery = is_array($metaQuery) ? $metaQuery : [];
        $metaQuery[] = ['key' => 'stock', 'value' => 0, 'type' => 'NUMERIC'];

        $query->set('meta_query', $metaQuery);
    }
}
```

## How it filters

- The request must hold one of the `options`. Føhn ignores any other value, so the URL cannot put a value of its own in the query.
- With `meta`, Føhn adds a clause to the `meta_query` of the list: the meta value must be the selected value.
- With `query`, Føhn calls the method with the query and the selected value. Add to the `meta_query` or the `tax_query`. Do not replace them: a sorted column and the other filters add their own clauses.
- Føhn changes only the main query of the list of the post type.

Choose a `key` that is not a WordPress query var. `year`, `name`, `s` or `author` would change the query twice.

## Callbacks are method names

A discovery item goes into the cache through `var_export()`, so an attribute cannot hold a closure. `query` is a method name that `apply()` resolves. It must be **public and static**, because `Timber\Post` has a protected constructor: there is no instance to call.

## Problems

Føhn does not add the dropdown, and reports it in `wp foehn inspect problems`, when:

- the class has no post type and the filter has no `postType`;
- `options` is empty;
- the filter has no `meta` and no `query`;
- `query` names a method that does not exist or is not public static.

## Where it registers

Only in the admin. The hooks are `restrict_manage_posts` and `pre_get_posts`. The attribute holds what the filter is, not the hooks.

## Related

- [#[AsAdminColumn]](./as-admin-column)
- [Guide: Post Types](/guide/post-types#admin-list-columns-and-filters)
