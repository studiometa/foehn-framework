# ACF Flexible Content

A page builder is often one ACF flexible content field with many layouts: a hero, a quote, an accordion, a table. Each layout has its fields and its template, and the same components are often ACF blocks too.

Føhn makes each layout a class. A class with `#[AsAcfLayout]` gives the fields of a layout, its template and the data of its template. An `#[AsAcfBlock]` class is a layout too, with no change: the same fields, the same `compose()` and the same template serve the block editor and the flexible content field. A flexible content field lists the classes it accepts, and the `flexible()` Twig function renders its rows, layout by layout.

## Requirements

- `studiometa/foehn-acf`. See [ACF Blocks](./acf-blocks#requirements).
- [ACF Pro](https://www.advancedcustomfields.com/pro/). Flexible content is a field type of ACF Pro. Without it, the editor does not show the field and `flexible()` prints nothing.

## Declare a layout

```php
<?php
// app/Layouts/QuoteLayout.php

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
        $fields->addTextarea('text', ['label' => 'Quote']);
        $fields->addText('source', ['label' => 'Source']);

        return $fields;
    }

    public function compose(array $layout, array $fields): array
    {
        return [
            'text' => trim($fields['text'] ?? ''),
            'source' => $fields['source'] ?? '',
        ];
    }
}
```

`compose()` returns the context of the template: an array or an [`Arrayable`](/api/arrayable) DTO. When there is nothing to change, return `$fields`. The class gets its constructor arguments from the container, as a block does.

The template is `flexible/<name>` by default, here `templates/flexible/quote.twig`. Set `template` in the attribute to use another one:

```twig
{# templates/flexible/quote.twig #}
<figure class="quote" id="{{ layout_id }}">
  <blockquote>{{ text }}</blockquote>
  {% if source %}
    <figcaption>{{ source }}</figcaption>
  {% endif %}
</figure>
```

Føhn adds these keys to what `compose()` returns, and replaces a key of the same name:

| Key            | Value                                                                        |
| -------------- | ---------------------------------------------------------------------------- |
| `layout`       | `{name, index, id}`: the array that `compose()` gets as `$layout`.           |
| `layout_id`    | `layout-<n>`, unique on the page: each row that `flexible()` renders adds 1. |
| `layout_name`  | The layout name, such as `quote`.                                            |
| `layout_index` | The index of the row in the field, from 0.                                   |

## Use an ACF block as a layout

An [`#[AsAcfBlock]`](./acf-blocks) class is a layout with no change. Its layout name is its block name without `acf/`: `#[AsAcfBlock(name: 'hero')]` is the layout `hero`.

A row of a block renders as the block renders: `compose()` gets the values of the row as `$fields`, the renderer adds the [keys of a block](./acf-blocks#what-the-renderer-adds), and `render()` gives the markup. The `$block` array has `name` (`acf/hero`), the `id` of the row (`layout-<n>`, also in `block_id`), and the `layout` array. `is_preview` is `false`, and `align`, `anchor` and the custom class are empty, because a row has no block supports.

```php
public function compose(array $block, array $fields): array
{
    $inFlexibleContent = isset($block['layout']);

    return $fields;
}
```

## List the layouts of a field

`AcfLayouts::of()` gives the layouts of a flexible content field, from the classes it accepts. Use it in any field definition: an `#[AsAcfFieldGroup]`, an `#[AsAcfBlock]` or another layout.

```php
<?php
// app/Fields/PageSectionsFields.php

namespace App\Fields;

use App\Blocks\HeroBlock;
use App\Layouts\QuoteLayout;
use Studiometa\Foehn\Acf\Layouts\AcfLayouts;
use Studiometa\Foehn\Attributes\AsAcfFieldGroup;
use Studiometa\Foehn\Contracts\AcfFieldGroupInterface;
use StoutLogic\AcfBuilder\FieldsBuilder;

#[AsAcfFieldGroup(name: 'page_sections', title: 'Sections', location: ['post_type' => 'page'])]
final class PageSectionsFields implements AcfFieldGroupInterface
{
    public static function fields(): FieldsBuilder
    {
        $fields = new FieldsBuilder('page_sections');
        $fields
            ->addFlexibleContent('sections', ['button_label' => 'Add a section'])
            ->addLayouts(AcfLayouts::of(HeroBlock::class, QuoteLayout::class));

        return $fields;
    }
}
```

The editor sees each layout with the `title` of its attribute. To give a layout ACF settings such as `display`, `min` or `max`, add it alone with `AcfLayouts::layout()`:

```php
$fields
    ->addFlexibleContent('sections')
    ->addLayouts(AcfLayouts::of(QuoteLayout::class))
    ->addLayout(AcfLayouts::layout(HeroBlock::class), ['max' => 1]);
```

`AcfLayouts::of()` throws an `InvalidArgumentException` when a class is not a layout, and when two classes of the same field have the same layout name.

## Render the field

`flexible()` reads a flexible content field and renders its rows in order:

```twig
{# templates/pages/page.twig #}
{{ flexible(post, 'sections') }}
```

The first argument is what the field belongs to: a Timber post, term or user, a post ID, or `'option'` for an options page. `flexible()` reads the field with the [transforms of block fields](./acf-blocks#automatic-field-transformation): an image is a `Timber\Image`, a relationship a `Timber\PostArrayObject`, at any depth. `AcfConfig::transformFields` turns them off for both.

With one argument, `flexible()` renders rows that you already have:

```twig
{{ flexible(post.meta('sections')) }}
```

`post.meta()` gives the values with the formatting of ACF, not with the transforms. Prefer `flexible(post, 'sections')`.

A row whose layout has no class is skipped. When `FoehnConfig::debug` is on, PHP shows a notice with the layout name.

## Nested flexible content

A layout can have a flexible content field of its own. List its layouts with `AcfLayouts::of()` in the fields of the layout, and render the rows that `compose()` gives with `flexible()`:

```php
#[AsAcfLayout(name: 'columns', title: 'Columns')]
final class ColumnsLayout implements AcfLayoutInterface
{
    public static function fields(): FieldsBuilder
    {
        $fields = new FieldsBuilder('columns');
        $fields->addFlexibleContent('items')->addLayouts(AcfLayouts::of(QuoteLayout::class, HeroBlock::class));

        return $fields;
    }

    public function compose(array $layout, array $fields): array
    {
        return $fields;
    }
}
```

```twig
{# templates/flexible/columns.twig #}
<div class="columns">{{ flexible(items) }}</div>
```

The values of the nested rows have the transforms too: ACF transforms the sub-fields at each depth when `flexible()` reads the field. A layout cannot list itself: `AcfLayouts::layout()` throws a `LogicException`.

## Keep the content when the code changes

ACF stores the layout name in each row (`acf_fc_layout`), and the values under the field names. It does not store the class name. So:

- **Rename or move a class**: the content stays. The keys of the fields come from the names of the field group, the field and the layout, not from the class.
- **Change the `name` of a layout**: the rows of the old name are lost. ACF does not show them, and `flexible()` skips them. Keep the name, and change the `title` to change what the editor sees.
- **An `#[AsAcfLayout]` and an `#[AsAcfBlock]` with the same name**: the `#[AsAcfLayout]` class renders the rows.

## Translate the layouts

A flexible content field has a translation mode of its own, and so has each field of a layout. The mode of the field is for the structure: `TranslationMode::Translate` mirrors the rows and the layouts of the source in each translation, and `TranslationMode::TranslateOnce` copies and translates them when the translation is created, and then leaves them to the translation. See [Repeaters and flexible content](/guide/translate#repeaters-and-flexible-content).

```php
$fields
    ->addFlexibleContent('sections', ['translation' => TranslationMode::TranslateOnce])
    ->addLayouts(AcfLayouts::of(HeroBlock::class, QuoteLayout::class));
```

The fields of a layout declare their own mode with the `translation` setting, as any other ACF field.

## Discovery and cache

`AcfLayoutDiscovery` finds the `#[AsAcfLayout]` and `#[AsAcfBlock]` classes on `init`, and keeps the class of each layout name for `flexible()`. It registers nothing with WordPress: the field group that lists the layouts registers the fields. The [discovery cache](./discovery-cache) keeps the layouts as it keeps the other items, so a new layout class needs `wp foehn discovery:generate` where the cache is on.

An `#[AsAcfLayout]` class that does not implement `AcfLayoutInterface` is skipped, and `wp foehn inspect problems` shows why.

## See Also

- [ACF Blocks](./acf-blocks)
- [ACF Field Fragments](./field-fragments)
- [API Reference: #[AsAcfLayout]](/api/as-acf-layout)
- [API Reference: AcfLayoutInterface](/api/acf-layout-interface)
