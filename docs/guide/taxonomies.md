# Taxonomies

Content needs groups of its own: the categories of a product, the type of an event, the city of an office. WordPress registers such groups with `register_taxonomy()` on `init`, and Timber needs a class map entry to give you your own term class. With Føhn, put `#[AsTaxonomy]` on a class that extends `Timber\Term`, and discovery does both.

## Basic Taxonomy

```php
<?php
// app/Taxonomies/ProductCategory.php

namespace App\Taxonomies;

use Studiometa\Foehn\Attributes\AsTaxonomy;
use Timber\Term;

#[AsTaxonomy(
    name: 'product_category',
    postTypes: ['product'],
    singular: 'Category',
    plural: 'Categories',
    hierarchical: true,
)]
final class ProductCategory extends Term
{
}
```

This registers the `product_category` taxonomy for the `product` post type, and maps `ProductCategory` in the Timber class map. The parameters of the attribute and their defaults are in the [`#[AsTaxonomy]` reference](/api/as-taxonomy).

## Generate a Taxonomy

```bash
wp foehn make:taxonomy genre --post-types=book --hierarchical
```

The command writes the class in `app/Taxonomies/`, or next to the taxonomies the project already declares. See [Scaffolding Commands](/guide/cli-scaffolding). Flush the rewrite rules after you add a taxonomy: `wp foehn rewrite:flush`.

## Full Configuration

```php
<?php

namespace App\Taxonomies;

use Studiometa\Foehn\Attributes\AsTaxonomy;
use Timber\Term;

#[AsTaxonomy(
    name: 'product_category',
    postTypes: ['product'],
    singular: 'Product Category',
    plural: 'Product Categories',
    public: true,
    hierarchical: true,
    showInRest: true,
    showAdminColumn: true,
    rewriteSlug: 'shop/category',
)]
final class ProductCategory extends Term
{
}
```

## Hierarchical vs Flat

### Hierarchical (like Categories)

```php
#[AsTaxonomy(
    name: 'product_category',
    postTypes: ['product'],
    hierarchical: true,
)]
final class ProductCategory extends Term {}
```

### Flat (like Tags)

```php
#[AsTaxonomy(
    name: 'product_tag',
    postTypes: ['product'],
    hierarchical: false,
)]
final class ProductTag extends Term {}
```

## Multiple Post Types

A taxonomy can be attached to multiple post types:

```php
#[AsTaxonomy(
    name: 'location',
    postTypes: ['event', 'team', 'office'],
    singular: 'Location',
    plural: 'Locations',
)]
final class Location extends Term {}
```

## Advanced Configuration

For arguments that the attribute does not have, implement the [`ConfiguresTaxonomy`](/api/configures-taxonomy) interface:

```php
<?php

namespace App\Taxonomies;

use Studiometa\Foehn\Attributes\AsTaxonomy;
use Studiometa\Foehn\Contracts\ConfiguresTaxonomy;
use Studiometa\Foehn\PostTypes\TaxonomyBuilder;
use Timber\Term;

#[AsTaxonomy(
    name: 'skill',
    postTypes: ['team'],
    singular: 'Skill',
    plural: 'Skills',
)]
final class Skill extends Term implements ConfiguresTaxonomy
{
    /**
     * Customize the taxonomy via the builder.
     */
    public static function configureTaxonomy(TaxonomyBuilder $builder): TaxonomyBuilder
    {
        return $builder
            ->mergeExtraArgs([
                'capabilities' => [
                    'manage_terms' => 'manage_skills',
                    'edit_terms' => 'edit_skills',
                    'delete_terms' => 'delete_skills',
                    'assign_terms' => 'assign_skills',
                ],
            ])
            ->setCustomLabels([
                'add_new_item' => 'Add New Skill',
                'search_items' => 'Search Skills',
            ]);
    }
}
```

## Using in Templates

```twig
{# Display product categories #}
{% set categories = post.terms('product_category') %}

{% if categories %}
<ul class="categories">
    {% for category in categories %}
        <li>
            <a href="{{ category.link }}">{{ category.name }}</a>
        </li>
    {% endfor %}
</ul>
{% endif %}
```

## Query by Taxonomy

```php
// Get products in a category
$products = Timber::get_posts([
    'post_type' => 'product',
    'tax_query' => [
        [
            'taxonomy' => 'product_category',
            'field' => 'slug',
            'terms' => 'electronics',
        ],
    ],
]);
```

## Organizing Files

Post types and taxonomies live in separate directories:

```
app/
├── Models/               # Custom post types
│   ├── Product.php
│   └── Event.php
└── Taxonomies/           # Custom taxonomies
    ├── ProductCategory.php
    ├── ProductTag.php
    ├── EventType.php
    └── Location.php
```

## See Also

- [Post Types](./post-types)
- [API Reference: #[AsTaxonomy]](/api/as-taxonomy)
