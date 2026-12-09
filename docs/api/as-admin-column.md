# #[AsAdminColumn]

Adds a column to the admin list of a post type (`edit.php`). The column shows a meta value or the HTML of a method, and its header can sort the list. See [Admin list columns and filters](/guide/post-types#admin-list-columns-and-filters).

The attribute is repeatable and goes on the model of the post type, as [`#[AsPostMeta]`](./as-post-meta) does.

## Signature

```php
<?php

namespace Studiometa\Foehn\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class AsAdminColumn
{
    public function __construct(
        public string $key,
        public string $label,
        public ?string $meta = null,
        public ?string $render = null,
        public bool $sortable = false,
        public bool $numeric = false,
        public ?string $sort = null,
        public ?string $after = null,
        public ?string $postType = null,
    ) {}
}
```

## Parameters

| Parameter  | Type      | Default  | Description                                                                                                                      |
| ---------- | --------- | -------- | -------------------------------------------------------------------------------------------------------------------------------- |
| `key`      | `string`  | required | The column id. It is also the `orderby` value of a sortable column                                                               |
| `label`    | `string`  | required | The column header. Føhn escapes it                                                                                               |
| `meta`     | `?string` | `null`   | The meta key that the column shows and sorts by                                                                                  |
| `render`   | `?string` | `null`   | The name of a **public static** method, `(int $postId): string`, that returns the HTML of a cell                                 |
| `sortable` | `bool`    | `false`  | `true` makes the header sort the list by `meta`                                                                                  |
| `numeric`  | `bool`    | `false`  | `true` sorts `meta` as a number, so 9 comes before 10                                                                            |
| `sort`     | `?string` | `null`   | The name of a **public static** method, `(WP_Query $query, string $order): void`, that sorts the list. Makes the column sortable |
| `after`    | `?string` | `null`   | The column after which this column goes. When it is `null` or not in the list, the column goes before the date                   |
| `postType` | `?string` | inferred | The post type of the list. Inferred from `#[AsPostType]` or `#[AsTimberModel]` on the same class                                 |

## Usage

```php
use Studiometa\Foehn\Attributes\AsAdminColumn;
use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Models\Post;

#[AsPostType(name: 'product', singular: 'Product', plural: 'Products')]
#[AsAdminColumn(key: 'price', label: 'Price', meta: 'price', sortable: true, numeric: true)]
#[AsAdminColumn(key: 'stock', label: 'Stock', render: 'stockColumn', after: 'title')]
final class Product extends Post
{
    public static function stockColumn(int $postId): string
    {
        $stock = (int) get_post_meta($postId, 'stock', true);

        return $stock > 0 ? esc_html((string) $stock) : '<strong>Out of stock</strong>';
    }
}
```

## The cell

- With `render`, the cell is the string that the method returns. The method escapes what it prints.
- Without `render`, the cell is the value of `meta`, escaped. A list of values shows with commas. An empty value shows a dash, as in the other columns of WordPress.

## Sorting

A sortable column sorts the list when a user clicks its header. The URL then has `orderby=<key>`.

- With `meta`, Føhn sorts the posts by the meta value, as text or, with `numeric: true`, as a number. A post with no value stays in the list: it comes first in ascending order and last in descending order.
- With `sort`, Føhn calls the method with the query and the order (`ASC` or `DESC`). The method sets the query vars, for example `meta_key` and `orderby`.

## Callbacks are method names

A discovery item goes into the cache through `var_export()`, so an attribute cannot hold a closure. `render` and `sort` are method names that `apply()` resolves. They must be **public and static**, because `Timber\Post` has a protected constructor: there is no instance to call.

## Problems

Føhn does not add the column, and reports it in `wp foehn inspect problems`, when:

- the class has no post type and the column has no `postType`;
- the column has no `meta` and no `render`;
- the column is `sortable` with no `meta` and no `sort`;
- `render` or `sort` names a method that does not exist or is not public static.

## Where it registers

Only in the admin. The hooks are `manage_{$postType}_posts_columns`, `manage_{$postType}_posts_custom_column`, `manage_edit-{$postType}_sortable_columns` and `pre_get_posts`. The attribute holds what the column is, not the hooks. If WordPress moves the post lists to DataViews, the same attribute can also describe a field of the Entity Fields API.

## Related

- [#[AsAdminFilter]](./as-admin-filter)
- [#[AsPostMeta]](./as-post-meta)
- [Guide: Post Types](/guide/post-types#admin-list-columns-and-filters)
