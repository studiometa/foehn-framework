# ConfiguresPostType

Changes the registration of a post type beyond what `#[AsPostType]` gives. Implement it on the model class of the post type.

## Signature

```php
<?php

namespace Studiometa\Foehn\Contracts;

use Studiometa\Foehn\PostTypes\PostTypeBuilder;

interface ConfiguresPostType
{
    public static function configurePostType(PostTypeBuilder $builder): PostTypeBuilder;
}
```

## Behavior

Discovery makes a `PostTypeBuilder` from the attribute, then calls `configurePostType()`, then registers the post type. A value that the method sets replaces the value of the attribute.

## PostTypeBuilder methods

| Method                                         | Sets                                      |
| ---------------------------------------------- | ----------------------------------------- |
| `setLabels(string $singular, string $plural)`  | The labels, built from the two names      |
| `setCustomLabels(array $labels)`               | Labels that replace the built labels      |
| `setPublic(bool)`                              | `public`                                  |
| `setHasArchive(bool)`                          | `has_archive`                             |
| `setShowInRest(bool)`                          | `show_in_rest`                            |
| `setMenuIcon(?string)`                         | `menu_icon`                               |
| `setMenuPosition(?int)`                        | `menu_position`                           |
| `setSupports(array)`                           | `supports`                                |
| `setTaxonomies(array)`                         | `taxonomies`                              |
| `setHierarchical(bool)`                        | `hierarchical`                            |
| `setRewriteSlug(?string)`                      | The slug of `rewrite`                     |
| `setRewrite(array\|false\|null)`               | The whole `rewrite` argument              |
| `setExtraArgs(array)`, `mergeExtraArgs(array)` | Other arguments of `register_post_type()` |

Each method returns the builder.

## Usage

```php
<?php

namespace App\Models;

use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Contracts\ConfiguresPostType;
use Studiometa\Foehn\Models\Post;
use Studiometa\Foehn\PostTypes\PostTypeBuilder;

#[AsPostType(name: 'project', singular: 'Project', plural: 'Projects')]
final class Project extends Post implements ConfiguresPostType
{
    public static function configurePostType(PostTypeBuilder $builder): PostTypeBuilder
    {
        return $builder
            ->setRewrite(['slug' => 'projects', 'with_front' => false])
            ->setMenuPosition(5);
    }
}
```

## Related

- [#[AsPostType]](./as-post-type)
- [Guide: Post Types](/guide/post-types)
- [ConfiguresTaxonomy](./configures-taxonomy)
