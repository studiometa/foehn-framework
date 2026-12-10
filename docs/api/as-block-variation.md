# #[AsBlockVariation]

Register a block variation: a block with preset attributes or inner blocks, which shows as its own item in the inserter.

The attribute works for core blocks and for theme blocks. Føhn registers the variation on the server, so it needs no editor JavaScript.

## Signature

```php
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class AsBlockVariation
{
    public function __construct(
        public string $block,
        public string $name,
        public string $title,
        public ?string $description = null,
        public ?string $icon = null,
        public ?string $category = null,
        public array $keywords = [],
        public array $attributes = [],
        public array $innerBlocks = [],
        public array $scope = [],
        public array $isActive = [],
        public bool $isDefault = false,
    ) {}

    public function toVariation(): array {}
}
```

## Parameters

| Parameter     | Type                   | Default | Description                                                                                   |
| ------------- | ---------------------- | ------- | --------------------------------------------------------------------------------------------- |
| `block`       | `string`               | —       | Name of the block that gets the variation (required)                                          |
| `name`        | `string`               | —       | Variation name, unique for the block (required)                                               |
| `title`       | `string`               | —       | Shown in the inserter (required)                                                              |
| `description` | `?string`              | `null`  | Shown in the inserter and in the block sidebar                                                |
| `icon`        | `?string`              | `null`  | Dashicon name. `null` keeps the icon of the block                                             |
| `category`    | `?string`              | `null`  | Block category. `null` keeps the category of the block                                        |
| `keywords`    | `list<string>`         | `[]`    | Search keywords                                                                               |
| `attributes`  | `array<string, mixed>` | `[]`    | Attribute values that the variation sets                                                      |
| `innerBlocks` | `list<mixed>`          | `[]`    | Inner blocks, as `[name, attributes, innerBlocks]` lists                                      |
| `scope`       | `list<string>`         | `[]`    | Where the variation shows: `'inserter'`, `'block'`, `'transform'`. `[]`: inserter and block   |
| `isActive`    | `list<string>`         | `[]`    | Attribute names whose values identify the variation on a block, so the editor shows its title |
| `isDefault`   | `bool`                 | `false` | Whether the variation replaces the block in the inserter                                      |

`isActive` takes attribute names only. The JavaScript form, a function, cannot be in a PHP attribute.

## Usage

The attribute is repeatable. Put it on any class. The class needs no interface or body:

```php
<?php

namespace App\Blocks;

use Studiometa\Foehn\Attributes\AsBlockVariation;

#[AsBlockVariation(
    block: 'core/group',
    name: 'card',
    title: 'Card',
    description: 'A group with a heading and a paragraph.',
    icon: 'id',
    attributes: ['className' => 'card'],
    innerBlocks: [['core/heading', ['level' => 3]], ['core/paragraph']],
    isActive: ['className'],
)]
final class BlockVariations {}
```

## Registration

`BlockVariationDiscovery` reads the attribute on any class and adds the variations to their block type through the `get_block_type_variations` filter, at `init`. WordPress applies the filter each time it reads the variations of a block type: for the editor, which gets them with the other block settings from the server, and for the REST API. The filter adds to the variations that the block type already has.

- The variations are ordered by class name. The variations of one class keep the order of their attributes.
- A variation for a block that is not registered does nothing.

## Related

- [Guide: Native Blocks](/guide/native-blocks#block-styles-and-variations)
- [`#[AsBlockStyle]`](./as-block-style)
- [`#[AsBlock]`](./as-block)
