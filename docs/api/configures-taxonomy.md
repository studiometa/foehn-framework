# ConfiguresTaxonomy

Changes the registration of a taxonomy beyond what `#[AsTaxonomy]` gives. Implement it on the term class of the taxonomy.

## Signature

```php
<?php

namespace Studiometa\Foehn\Contracts;

use Studiometa\Foehn\PostTypes\TaxonomyBuilder;

interface ConfiguresTaxonomy
{
    public static function configureTaxonomy(TaxonomyBuilder $builder): TaxonomyBuilder;
}
```

## Behavior

Discovery makes a `TaxonomyBuilder` from the attribute, then calls `configureTaxonomy()`, then registers the taxonomy. A value that the method sets replaces the value of the attribute.

## TaxonomyBuilder methods

| Method                                         | Sets                                     |
| ---------------------------------------------- | ---------------------------------------- |
| `setLabels(string $singular, string $plural)`  | The labels, built from the two names     |
| `setCustomLabels(array $labels)`               | Labels that replace the built labels     |
| `setPostTypes(array)`                          | The post types of the taxonomy           |
| `setPublic(bool)`                              | `public`                                 |
| `setHierarchical(bool)`                        | `hierarchical`                           |
| `setShowInRest(bool)`                          | `show_in_rest`                           |
| `setShowAdminColumn(bool)`                     | `show_admin_column`                      |
| `setRewriteSlug(?string)`                      | The slug of `rewrite`                    |
| `setRewrite(array\|false\|null)`               | The whole `rewrite` argument             |
| `setExtraArgs(array)`, `mergeExtraArgs(array)` | Other arguments of `register_taxonomy()` |

Each method returns the builder.

## Usage

```php
<?php

namespace App\Taxonomies;

use Studiometa\Foehn\Attributes\AsTaxonomy;
use Studiometa\Foehn\Contracts\ConfiguresTaxonomy;
use Studiometa\Foehn\PostTypes\TaxonomyBuilder;
use Timber\Term;

#[AsTaxonomy(name: 'skill', postTypes: ['project'], singular: 'Skill', plural: 'Skills')]
final class Skill extends Term implements ConfiguresTaxonomy
{
    public static function configureTaxonomy(TaxonomyBuilder $builder): TaxonomyBuilder
    {
        return $builder->mergeExtraArgs(['show_tagcloud' => false]);
    }
}
```

## Related

- [#[AsTaxonomy]](./as-taxonomy)
- [Guide: Taxonomies](/guide/taxonomies)
- [ConfiguresPostType](./configures-post-type)
