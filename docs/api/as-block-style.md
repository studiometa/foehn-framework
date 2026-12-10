# #[AsBlockStyle]

Register a block style: an alternative look of a block, which an author picks in the "Styles" panel of the block. WordPress adds the class `is-style-<name>` to a block with the style.

The attribute works for core blocks and for theme blocks.

## Signature

```php
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class AsBlockStyle
{
    public function __construct(
        public string|array $block,
        public string $name,
        public string $label,
        public bool $isDefault = false,
        public ?string $inlineStyle = null,
        public ?string $styleHandle = null,
        public array $styleData = [],
    ) {}

    public function blocks(): array {}
}
```

## Parameters

| Parameter     | Type                   | Default | Description                                                                                         |
| ------------- | ---------------------- | ------- | --------------------------------------------------------------------------------------------------- |
| `block`       | `string\|list<string>` | —       | Block name, or block names, that get the style (required)                                           |
| `name`        | `string`               | —       | Style name (required). WordPress adds the class `is-style-<name>`                                   |
| `label`       | `string`               | —       | Shown in the "Styles" panel (required)                                                              |
| `isDefault`   | `bool`                 | `false` | Whether the style is the default style of the block                                                 |
| `inlineStyle` | `?string`              | `null`  | CSS that WordPress prints on the pages and in the editor                                            |
| `styleHandle` | `?string`              | `null`  | Handle of a registered stylesheet that WordPress loads with the style. Register the handle yourself |
| `styleData`   | `array`                | `[]`    | Styles in the theme.json format, for the blocks with the style                                      |

## Usage

The attribute is repeatable. Put it on any class. The class needs no interface or body:

```php
<?php

namespace App\Blocks;

use Studiometa\Foehn\Attributes\AsBlockStyle;

#[AsBlockStyle(
    block: 'core/image',
    name: 'polaroid',
    label: 'Polaroid',
    inlineStyle: '.wp-block-image.is-style-polaroid img { border: 12px solid #fff; }',
)]
#[AsBlockStyle(block: ['core/quote', 'core/pullquote'], name: 'serif', label: 'Serif')]
final class BlockStyles {}
```

Without `inlineStyle`, `styleHandle` or `styleData`, the style only adds its class: write the CSS for `.is-style-<name>` in the stylesheet of the theme.

## Registration

`BlockStyleDiscovery` reads the attribute on any class and calls `register_block_style()` for each block name, at `init`. WordPress keeps the styles in its registry on the server. It gives them to the editor for core blocks and for theme blocks, and it prints the inline style when a block renders. A style must not have the name of a style that the block already has.

## Related

- [Guide: Native Blocks](/guide/native-blocks#block-styles-and-variations)
- [`#[AsBlockVariation]`](./as-block-variation)
- [`#[AsBlock]`](./as-block)
