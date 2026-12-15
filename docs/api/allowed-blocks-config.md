# AllowedBlocksConfig

The blocks that the block editor offers, for all posts, for each post type and for each page template. Write it in `app/allowed-blocks.config.php`.

## Signature

```php
<?php

namespace Studiometa\Foehn\Config;

final readonly class AllowedBlocksConfig
{
    public function __construct(
        public ?array $blocks = null,
        public array $postTypes = [],
        public array $templates = [],
    );

    public function for(string $postType, ?string $template = null): ?array;
}
```

## Properties

| Property    | Type                          | Default | Description                                                                                                                                     |
| ----------- | ----------------------------- | ------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| `blocks`    | `list<string>\|null`          | `null`  | The blocks of all posts. `null` allows all the registered blocks                                                                                |
| `postTypes` | `array<string, list<string>>` | `[]`    | The blocks of each post type, by post type name. Replaces `blocks` for the posts of that type                                                   |
| `templates` | `array<string, list<string>>` | `[]`    | The blocks of each page template, by template name: the file without `.php` (`page-landing`, `templates/landing`). Replaces the two other lists |

An entry is a block name (`core/heading`) or a pattern with `*` (`acf/*`, `core/*`, `theme/product-*`). A pattern matches the registered blocks whose whole name it matches. A block name stays in the list, registered or not.

## Which List Applies

The most specific list wins, and it **replaces** the others:

1. the list of the page template of the post, in `templates`;
2. else the list of its post type, in `postTypes`;
3. else `blocks`.

When none applies, the editor offers all the blocks. An empty list (`[]`) offers no block.

`for()` gives the list that applies to a post type and a template name, before Føhn expands the patterns.

## Usage

```php
<?php
// app/allowed-blocks.config.php

use Studiometa\Foehn\Config\AllowedBlocksConfig;

$content = ['core/paragraph', 'core/heading', 'core/list', 'core/list-item', 'acf/*'];

return new AllowedBlocksConfig(
    blocks: $content,
    postTypes: [
        'product' => ['core/paragraph', 'acf/product-*'],
    ],
    templates: [
        // Extends the global list: spread it into the list of the template.
        'page-landing' => [...$content, 'core/columns', 'core/column'],
    ],
);
```

## Related

- [Guide: Allowed blocks](/guide/block-editor#allowed-blocks)
- [Guide: Page templates](/guide/template-controllers#page-templates)
