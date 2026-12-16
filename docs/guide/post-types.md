# Post Types

A site has content that is not a post or a page: products, events, team members. WordPress registers such content with `register_post_type()` on `init`, and Timber needs a class map entry to give you your own model class. With Føhn, one class does both: put `#[AsPostType]` on a model class, and discovery registers the post type and maps the class in Timber.

## Basic Post Type

```php
<?php
// app/Models/Product.php

namespace App\Models;

use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Models\Post;

#[AsPostType(
    name: 'product',
    singular: 'Product',
    plural: 'Products',
)]
final class Product extends Post
{
}
```

This registers the `product` post type with default arguments, maps `Product` in the Timber class map, and gives the class the query methods of the `QueriesPostType` trait. `Timber::get_post()` and `post` in a template then give a `Product`. The parameters of the attribute and their defaults are in the [`#[AsPostType]` reference](/api/as-post-type).

::: tip Base Models
Extend `Studiometa\Foehn\Models\Post` instead of `Timber\Post` to get built-in query methods like `Product::query()`, `Product::all()`, `Product::find()`, etc. See [Querying Posts](./querying-posts) for details.
:::

## Generate a Post Type

`wp foehn make:post-type` writes the model in `app/Models/`:

```bash
wp foehn make:post-type event --rewrite-slug=events --meta=start_date,venue,capacity:integer
```

The class extends `Studiometa\Foehn\Models\Post`. Each `--meta` field gets a `#[AsPostMeta]` and a typed accessor. See [Scaffolding Commands](/guide/cli-scaffolding#post-types) for every option.

After you add a post type, or change its `rewriteSlug`, flush the rewrite rules:

```bash
wp foehn rewrite:flush
```

`wp foehn inspect post-types` lists each post type with its model, taxonomies and meta keys.

## Full Configuration

```php
<?php

namespace App\Models;

use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Models\Post;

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
}
```

## Custom Methods

Add business logic directly to your post type class:

```php
<?php

namespace App\Models;

use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Models\Post;

#[AsPostType(
    name: 'product',
    singular: 'Product',
    plural: 'Products',
    hasArchive: true,
    menuIcon: 'dashicons-cart',
)]
final class Product extends Post
{
    /**
     * Get the product price.
     */
    public function price(): ?float
    {
        $price = $this->meta('price');
        return $price ? (float) $price : null;
    }

    /**
     * Get the formatted price.
     */
    public function formattedPrice(): string
    {
        $price = $this->price();
        return $price ? sprintf('$%.2f', $price) : 'Price on request';
    }

    /**
     * Check if the product is on sale.
     */
    public function isOnSale(): bool
    {
        return (bool) $this->meta('on_sale');
    }

    /**
     * Get the sale price if on sale.
     */
    public function salePrice(): ?float
    {
        if (!$this->isOnSale()) {
            return null;
        }

        $salePrice = $this->meta('sale_price');
        return $salePrice ? (float) $salePrice : null;
    }

    /**
     * Get related products using the fluent query builder.
     *
     * @return list<self>
     */
    public function relatedProducts(int $limit = 4): array
    {
        $categories = $this->terms('product_category');
        if (empty($categories)) {
            return [];
        }

        return static::query()
            ->whereTax('product_category', wp_list_pluck($categories, 'term_id'), field: 'term_id')
            ->exclude($this->ID)
            ->limit($limit)
            ->get();
    }
}
```

## Custom Fields

An accessor that reads `$this->meta('price')` works whether or not the key is declared. Declaring it is what makes the field exist to everything outside your PHP: the REST API, block bindings, and, when the post type supports `custom-fields`, the block editor.

```php
#[AsPostType(name: 'product', singular: 'Product', plural: 'Products')]
#[AsPostMeta(key: 'price', type: 'number', description: 'Price in euros')]
#[AsPostMeta(key: 'sku', showInRest: false, sanitize: 'sanitizeSku')]
#[AsPostMeta(key: 'gallery', type: 'integer', single: false)]
final class Product extends Post
{
    public function price(): ?float
    {
        $price = $this->meta('price');

        return $price ? (float) $price : null;
    }

    public static function sanitizeSku(mixed $value): string
    {
        return strtoupper((string) $value);
    }
}
```

The subtype is read off the model: `#[AsPostMeta]` on a class carrying `#[AsPostType(name: 'product')]` registers the key for products alone. That matters more than it looks — `register_meta()` with no `object_subtype` registers a key for **every** post type.

A key that is `single` and shown in REST is bindable through core's own `core/post-meta` source, with no binding of your own to write:

```html
<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"core/post-meta","args":{"key":"price"}}}}} -->
<p></p>
<!-- /wp:paragraph -->
```

Two rules worth knowing before you write one:

- **`sanitize` names a public static method, never a closure.** Discovery items reach the cache through `var_export()`, so a closure works in development and fails only where caching is on. Static because `Timber\Post` has a protected constructor: there is no instance to call.
- **`array` and `object` types need an explicit `schema`.** WordPress cannot describe their contents, and says so only under `WP_DEBUG`; Føhn refuses the declaration instead.

A key can say how it is translated: `#[AsPostMeta(key: 'subtitle', translation: TranslationMode::Translate)]`. `studiometa/foehn-translate` writes `wpml-config.xml` from these declarations. See [Declare how each field is translated](/guide/translate#declare-how-each-field-is-translated).

### Editing the values

#### The Fields meta box

Give a key a `control` and Føhn adds a field for it to a "Fields" meta box on the edit screen of its post type. The fields are the native ones a [settings page](/guide/settings-pages) draws, in the same `form-table`, so the two forms look the same. Keys without a `control` get no field.

```php
#[AsPostType(name: 'event', singular: 'Event', plural: 'Events')]
#[AsPostMeta(key: 'subtitle', control: 'text', label: 'Subtitle', description: 'Shown under the title')]
#[AsPostMeta(key: 'contact', control: 'email', label: 'Contact')]
#[AsPostMeta(key: 'seats', type: 'integer', control: 'number', label: 'Seats')]
#[AsPostMeta(key: 'room', control: 'select', label: 'Room', options: ['main' => 'Main hall', 'small' => 'Small hall'])]
#[AsPostMeta(key: 'featured', type: 'boolean', control: 'checkbox', label: 'Featured')]
final class Event extends Post {}
```

| `control`                                  | `type`                | Saved through                                                   |
| ------------------------------------------ | --------------------- | --------------------------------------------------------------- |
| `text`, `tel`                              | `string`              | `sanitize_text_field()`                                         |
| `textarea`                                 | `string`              | `sanitize_textarea_field()`                                     |
| `email`                                    | `string`              | `sanitize_email()`                                              |
| `url`                                      | `string`              | `esc_url_raw()`                                                 |
| `number`                                   | `integer` or `number` | `absint()` or `floatval()`                                      |
| `select`, with `options` as value => label | `string` or `integer` | Keeps one of the options                                        |
| `checkbox`                                 | `boolean`             | `rest_sanitize_boolean()`: an unchecked box is saved as `false` |

`label` is the field label (the key when it is empty), and `description` is the help text under the field. A key with a `sanitize` method is saved through that method instead.

The meta box works in the classic editor and in the block editor, which shows meta boxes below the content. A save:

- needs the meta box nonce, the right to edit the post, and the `capability` of each key. The meta box does not show a field the user cannot write;
- changes only the keys in the request. A REST client, an import or `wp post meta update` saves the post without the form, and the values stay;
- deletes a key whose field is empty, so the registered `default` applies again.

Føhn reports a `control` it cannot draw for the key's `type`, a `select` without `options`, a key that is not single post meta, and a key with no post type, and does not register that key.

For repeaters, flexible content, conditional logic, relations or a media picker, use ACF.

#### Without a control

Without a `control`, `#[AsPostMeta]` registers the key and adds no field to the admin. WordPress puts `meta` in a post type's REST response only when the type supports `custom-fields`, so add `'custom-fields'` to `supports` for the block editor to read and save the key. With that support:

- the Custom Fields panel (Preferences > General > Advanced) lists the keys that do not start with `_`, as text;
- a block bound to the key through `core/post-meta` shows the value in the editor and saves an edit to the meta.

Without it, a bound block still prints the value on the front end. For a form with more than the controls above (date picker, repeater), use an ACF field group on the same key. `wp post meta update <id> <key> <value>` writes a value from the command line; the `sanitize` method runs there too.

Declaring a key that ACF also manages is fine, and is the migration path: ACF keeps the editing UI, the declaration adds the REST schema. See [#[AsPostMeta]](/api/as-post-meta) for every parameter.

## Admin list columns and filters

`#[AsAdminColumn]` adds a column to the admin list of a post type, and `#[AsAdminFilter]` adds a dropdown above it. Both go on the model, as `#[AsPostMeta]` does, and take the post type from its `#[AsPostType]`.

```php
use Studiometa\Foehn\Attributes\AsAdminColumn;
use Studiometa\Foehn\Attributes\AsAdminFilter;
use Studiometa\Foehn\Attributes\AsPostMeta;
use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Models\Post;
use WP_Query;

#[AsPostType(name: 'event', singular: 'Event', plural: 'Events')]
#[AsPostMeta(key: 'seats', type: 'integer', control: 'number', label: 'Seats')]
#[AsPostMeta(key: 'room', control: 'select', label: 'Room', options: self::ROOMS)]
#[AsAdminColumn(key: 'seats', label: 'Seats', meta: 'seats', sortable: true, numeric: true)]
#[AsAdminColumn(key: 'room', label: 'Room', render: 'roomColumn')]
#[AsAdminFilter(key: 'room', label: 'All rooms', options: self::ROOMS, meta: 'room')]
#[AsAdminFilter(key: 'full', label: 'All events', options: ['yes' => 'Full'], query: 'filterFull')]
final class Event extends Post
{
    public const array ROOMS = ['main' => 'Main hall', 'small' => 'Small hall'];

    public static function roomColumn(int $postId): string
    {
        $room = (string) get_post_meta($postId, 'room', true);

        return esc_html(self::ROOMS[$room] ?? $room);
    }

    public static function filterFull(WP_Query $query, string $value): void
    {
        $metaQuery = $query->get('meta_query');
        $metaQuery = is_array($metaQuery) ? $metaQuery : [];
        $metaQuery[] = ['key' => 'seats', 'value' => 0, 'type' => 'NUMERIC'];

        $query->set('meta_query', $metaQuery);
    }
}
```

A column:

- shows the value of its `meta` key, escaped, or the HTML that its `render` method returns;
- goes before the date column, or after the column that `after` names;
- sorts the list when it is `sortable` (by `meta`, as a number with `numeric: true`) or has a `sort` method. A post with no value stays in the sorted list.

A filter:

- shows `label` as its first option, then its `options`;
- keeps the posts whose `meta` is the selected value, or calls its `query` method with the selected value;
- ignores a value that is not one of its `options`.

`render`, `sort` and `query` are names of public static methods on the class, never closures, for the same reason as `sanitize`. Føhn adds the columns and filters only in the admin, on the hooks of the classic list table. Føhn reports a declaration with nothing to show or to filter by, or a method that does not exist, and does not add it. See [#[AsAdminColumn]](/api/as-admin-column) and [#[AsAdminFilter]](/api/as-admin-filter) for every parameter.

## Using in Templates

Your custom methods are available in Twig templates:

```twig
{# templates/pages/single-product.twig #}
{% extends 'layouts/base.twig' %}

{% block content %}
<article class="product">
    <h1>{{ post.title }}</h1>

    {% if post.thumbnail %}
        <img src="{{ post.thumbnail.src('large') }}" alt="{{ post.title }}">
    {% endif %}

    <div class="product-price">
        {% if post.isOnSale %}
            <span class="original-price">{{ post.formattedPrice }}</span>
            <span class="sale-price">${{ post.salePrice|number_format(2) }}</span>
        {% else %}
            <span class="price">{{ post.formattedPrice }}</span>
        {% endif %}
    </div>

    <div class="product-content">
        {{ post.content }}
    </div>

    {% set related = post.relatedProducts(4) %}
    {% if related %}
        <section class="related-products">
            <h2>Related Products</h2>
            <div class="grid">
                {% for product in related %}
                    {% include 'partials/product-card.twig' with { product: product } %}
                {% endfor %}
            </div>
        </section>
    {% endif %}
</article>
{% endblock %}
```

## Advanced Configuration

For arguments that the attribute does not have, implement the [`ConfiguresPostType`](/api/configures-post-type) interface:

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
    /**
     * Customize the post type via the builder.
     */
    public static function configurePostType(PostTypeBuilder $builder): PostTypeBuilder
    {
        return $builder
            ->mergeExtraArgs([
                'capability_type' => 'event',
                'map_meta_cap' => true,
            ])
            ->setCustomLabels([
                'menu_name' => 'Calendar',
                'all_items' => 'All Events',
            ]);
    }
}
```

## Multiple Post Types

Each post type is a separate class:

```
app/Models/
├── Product.php
├── Event.php
├── Team.php
├── Testimonial.php
└── Portfolio.php
```

## See Also

- [Querying Posts](./querying-posts)
- [Taxonomies](./taxonomies)
- [API Reference: #[AsPostType]](/api/as-post-type)
