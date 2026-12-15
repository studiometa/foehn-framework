# AcfLayoutInterface

Interface for the layouts of ACF flexible content fields, with [`#[AsAcfLayout]`](./as-acf-layout).

::: tip Package
This interface comes from `studiometa/foehn-acf`. Install it with `composer require studiometa/foehn-acf`.
:::

## Signature

```php
<?php

namespace Studiometa\Foehn\Contracts;

use StoutLogic\AcfBuilder\FieldsBuilder;

interface AcfLayoutInterface
{
    /**
     * Define the ACF fields of the layout.
     */
    public static function fields(): FieldsBuilder;

    /**
     * Compose data for the template.
     *
     * @param array{name: string, index: int, id: string} $layout
     * @param array<string, mixed> $fields Field values of the row, keyed by field name
     * @return array<string, mixed>|Arrayable
     */
    public function compose(array $layout, array $fields): array|Arrayable;
}
```

## Methods

### fields()

Gives the fields of the layout with `stoutlogic/acf-builder`. The name of the builder is not used: `AcfLayouts::of()` names the layout and the keys of its fields after the `name` of the attribute.

### compose()

Gives the context of the template. `$layout` has the layout name, the index of the row in the field and an ID that is unique on the page. `$fields` has the values of the row, with the [transforms of block fields](/guide/acf-blocks#automatic-field-transformation) when `flexible()` read the field. Return `$fields` when there is nothing to change, or an [`Arrayable`](./arrayable) DTO.

The template gets the context with `layout`, `layout_id`, `layout_name` and `layout_index` added. See [the guide](/guide/acf-flexible-content#declare-a-layout).

## Related

- [Guide: ACF Flexible Content](/guide/acf-flexible-content)
- [`#[AsAcfLayout]`](./as-acf-layout)
- [`AcfBlockInterface`](./acf-block-interface)
