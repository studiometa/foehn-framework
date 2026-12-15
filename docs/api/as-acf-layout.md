# #[AsAcfLayout]

Register a class as a layout of ACF flexible content fields.

::: tip Package
This attribute comes from `studiometa/foehn-acf`. Install it with `composer require studiometa/foehn-acf`. Flexible content needs ACF Pro.
:::

## Signature

```php
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsAcfLayout
{
    public function __construct(
        public string $name,
        public string $title,
        public ?string $template = null,
    ) {}

    public function getTemplate(): string {}
}
```

## Parameters

| Parameter  | Type      | Default | Description                                                                                         |
| ---------- | --------- | ------- | --------------------------------------------------------------------------------------------------- |
| `name`     | `string`  | —       | Layout name, stored in each row (`acf_fc_layout`). A new name loses the rows of the old one         |
| `title`    | `string`  | —       | Layout label in the editor                                                                          |
| `template` | `?string` | `null`  | Twig template without extension. `null` renders `flexible/<name>`, which `getTemplate()` gives back |

## Usage

```php
<?php

namespace App\Layouts;

use Studiometa\Foehn\Attributes\AsAcfLayout;
use Studiometa\Foehn\Contracts\AcfLayoutInterface;
use StoutLogic\AcfBuilder\FieldsBuilder;

#[AsAcfLayout(name: 'quote', title: 'Quote')]
final class QuoteLayout implements AcfLayoutInterface
{
    public static function fields(): FieldsBuilder
    {
        $fields = new FieldsBuilder('quote');
        $fields->addTextarea('text');

        return $fields;
    }

    public function compose(array $layout, array $fields): array
    {
        return $fields;
    }
}
```

A flexible content field accepts the layout when its fields list it with `AcfLayouts::of(QuoteLayout::class)`, and <code v-pre>{{ flexible(post, 'sections') }}</code> renders its rows with `templates/flexible/quote.twig`.

## Requirements

The class must implement [`AcfLayoutInterface`](./acf-layout-interface). An [`#[AsAcfBlock]`](./as-acf-block) class is a layout too, with its block name as layout name.

## Related

- [Guide: ACF Flexible Content](/guide/acf-flexible-content)
- [`AcfLayoutInterface`](./acf-layout-interface)
- [`#[AsAcfBlock]`](./as-acf-block)
