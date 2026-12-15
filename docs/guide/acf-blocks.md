# ACF Blocks

An editor needs a block with a repeater, a media picker or conditional fields, and you do not want to write a React edit component for it. An ACF block gives that editing UI from a list of fields in PHP.

`#[AsAcfBlock]` declares the block on a class. The class gives its fields with `stoutlogic/acf-builder`, makes the template context in `compose()` and renders a view in `render()`. Discovery registers the block and its field group on `acf/init`. The block name gets the `acf/` prefix: `name: 'hero'` gives `acf/hero`.

## Requirements

ACF is an optional package. Custom fields do not need it: [`#[AsPostMeta]`](/api/as-post-meta) registers a meta key with a REST schema, which makes it bindable, and puts it in the block editor when the post type supports `custom-fields`. ACF is the better answer when the editing UI matters — repeaters, flexible content, conditional logic, media pickers.

```bash
composer require studiometa/foehn-acf
```

- [ACF Pro](https://www.advancedcustomfields.com/pro/) installed and active. Blocks and options pages need ACF Pro. Field groups on posts and terms work with the free version of ACF.
- `studiometa/foehn-acf`, which brings `stoutlogic/acf-builder` with it

Nothing registers when ACF is absent: each discovery guards on the function it needs. The classes keep their `Studiometa\Foehn\` namespaces, so a project upgrading from 0.4 changes one Composer requirement and no imports.

## Generate a block

The `foehn-acf` package adds a generator for the class:

```bash
wp foehn-acf make:acf-block Hero --dry-run
```

Remove `--dry-run` to write the file. See [ACF commands](/guide/cli-scaffolding#acf-commands).

## Basic ACF Block

```php
<?php
// app/Blocks/Hero/HeroBlock.php

namespace App\Blocks\Hero;

use Studiometa\Foehn\Attributes\AsAcfBlock;
use Studiometa\Foehn\Contracts\AcfBlockInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use StoutLogic\AcfBuilder\FieldsBuilder;

#[AsAcfBlock(
    name: 'hero',
    title: 'Hero Banner',
    category: 'design',
    icon: 'cover-image',
)]
final readonly class HeroBlock implements AcfBlockInterface
{
    public function __construct(
        private ViewEngineInterface $view,
    ) {}

    public static function fields(): FieldsBuilder
    {
        return (new FieldsBuilder('hero'))
            ->addText('title', ['label' => 'Title'])
            ->addWysiwyg('content', ['label' => 'Content'])
            ->addImage('background', ['label' => 'Background Image']);
    }

    public function compose(array $block, array $fields): array
    {
        return [
            'title' => $fields['title'] ?? '',
            'content' => $fields['content'] ?? '',
            'background' => $fields['background'] ?? null,
        ];
    }

    public function render(array $context, bool $isPreview = false): string
    {
        return $this->view->render('blocks/hero', $context);
    }
}
```

## Template

```twig
{# templates/blocks/hero.twig #}
<section class="hero" id="{{ block_id }}">
    {% if background %}
        <img
            class="hero__background"
            src="{{ background.src('full') }}"
            alt="{{ background.alt }}"
        >
    {% endif %}

    <div class="hero__content">
        {% if title %}
            <h1 class="hero__title">{{ title }}</h1>
        {% endif %}

        {% if content %}
            <div class="hero__text">{{ content }}</div>
        {% endif %}
    </div>
</section>
```

On the site, Føhn puts the block supports on the first tag of the rendered markup, as the editor does: the classes and inline styles of the alignment, colors, spacing, typography and border supports, the anchor `id` and the custom class. The template keeps its own classes, a support style comes after its own style, and the anchor replaces its `id`. Do not print these attributes in the template, and do not call `get_block_wrapper_attributes()`. In the editor preview ACF puts them on its own wrapper, so the template is rendered unchanged there.

## What the renderer adds

`compose()` returns an array or an [`Arrayable`](/api/arrayable) DTO. The renderer converts a DTO with `toArray()`. Then it adds these keys to the context, and replaces a key of the same name that `compose()` returned:

| Key           | Value                                                                                                      |
| ------------- | ---------------------------------------------------------------------------------------------------------- |
| `block`       | The block array that ACF gives to the render callback.                                                     |
| `block_id`    | The block ID of ACF, or a `uniqid('block-')` when ACF gives none.                                          |
| `block_name`  | The full block name, such as `acf/hero`.                                                                   |
| `block_class` | `wp-block-acf-<name>`, then `align<value>` when the block is aligned, then the custom class of the editor. |
| `is_preview`  | `true` in the editor preview.                                                                              |
| `align`       | The alignment, or `''`.                                                                                    |
| `anchor`      | The anchor, or `''`.                                                                                       |

## Field Values

`$fields` holds what [`get_fields()`](https://www.advancedcustomfields.com/resources/get_fields/) returns for the block. ACF loads the block's data before it calls the render callback, so the values are formatted and nested like the values of a post:

```php
[
    'title' => 'Hello',
    'show_cta' => true,
    'meta' => ['label' => 'New', 'icon' => $icon], // Timber\Image
    'items' => [
        ['heading' => 'First', 'picture' => $picture], // Timber\Image
        ['heading' => 'Second', 'picture' => false],
    ],
]
```

Do not read `$block['data']`. It is what ACF stores in the block comment: flat and unformatted (`items: 2`, `items_0_heading`, `meta_label`, image IDs, `"1"` for a true/false), or keyed by field key in a block template.

## Automatic Field Transformation

By default, Føhn automatically transforms ACF field values into Timber objects. This means you don't need to manually convert image IDs to `Timber\Image`, post IDs to `Timber\Post`, etc.

While it reads the block's fields, Føhn replaces ACF's formatting of the types below with Timber's ACF transforms, the way Timber does for `$post->meta($name, ['transform_value' => true])`. The other types keep ACF's formatting. A `get_field()` call in the block's own code still returns ACF's formatting.

### Enabled by Default

Field transformation is enabled by default. To disable it, create an ACF config file. Every field then has ACF's formatting: an image is what its `return_format` gives, an array by default.

```php
<?php
// app/acf.config.php

use Studiometa\Foehn\Config\AcfConfig;

return new AcfConfig(
    transformFields: false,
);
```

### Transformed Field Types

| ACF Field Type     | Timber Type                                      |
| ------------------ | ------------------------------------------------ |
| `image`            | `Timber\Image`                                   |
| `gallery`          | `Timber\PostArrayObject` of images               |
| `file`             | `Timber\Attachment`                              |
| `post_object`      | `Timber\Post` (or `PostArrayObject` if multiple) |
| `relationship`     | `Timber\PostArrayObject`                         |
| `taxonomy`         | `Timber\Term` (or array of Terms)                |
| `user`             | `Timber\User` (or array of Users)                |
| `date_picker`      | `DateTimeImmutable`                              |
| `date_time_picker` | `DateTimeImmutable`                              |

### Nested Fields Support

Transformation works recursively for nested field types:

- **Repeater**: Each row's sub-fields are transformed
- **Flexible Content**: Each layout's sub-fields are transformed
- **Group**: All sub-fields are transformed

### Example: Before and After

**Without transformation** (manual conversion required):

```php
public function compose(array $block, array $fields): array
{
    $context = $fields;

    // Manual transformation for every image field
    if (!empty($fields['image'])) {
        $context['image'] = Timber::get_image($fields['image']);
    }

    // Manual transformation for relationships
    if (!empty($fields['related_posts'])) {
        $context['related_posts'] = Timber::get_posts($fields['related_posts']);
    }

    return $context;
}
```

**With transformation** (automatic):

```php
public function compose(array $block, array $fields): array
{
    // $fields['image'] is already a Timber\Image
    // $fields['related_posts'] is already a Timber\PostArrayObject
    return $fields;
}
```

### In Twig Templates

With automatic transformation, you can use Timber's full API directly:

```twig
{# Image fields #}
<img
    src="{{ image.src('large') }}"
    alt="{{ image.alt }}"
    srcset="{{ image.srcset }}"
    width="{{ image.width }}"
    height="{{ image.height }}"
>

{# Gallery fields #}
{% for item in gallery %}
    <img src="{{ item.src('thumbnail') }}" alt="{{ item.alt }}">
{% endfor %}

{# Relationship fields #}
{% for post in related_posts %}
    <a href="{{ post.link }}">{{ post.title }}</a>
{% endfor %}

{# Date fields #}
<time datetime="{{ date|date('Y-m-d') }}">
    {{ date|date('F j, Y') }}
</time>
```

## Full Configuration

```php
#[AsAcfBlock(
    name: 'testimonial',
    title: 'Testimonial',
    category: 'text',
    icon: 'format-quote',
    description: 'Display a customer testimonial',
    keywords: ['quote', 'review', 'customer'],
    mode: 'preview',
    supports: [
        'align' => true,
        'mode' => true,
        'jsx' => true,
    ],
    postTypes: ['page', 'post'],
)]
final readonly class TestimonialBlock implements AcfBlockInterface {}
```

## Complex Fields Example

```php
<?php

namespace App\Blocks\Features;

use Studiometa\Foehn\Attributes\AsAcfBlock;
use Studiometa\Foehn\Contracts\AcfBlockInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use StoutLogic\AcfBuilder\FieldsBuilder;

#[AsAcfBlock(
    name: 'features',
    title: 'Features Grid',
    category: 'design',
    icon: 'grid-view',
)]
final readonly class FeaturesBlock implements AcfBlockInterface
{
    public function __construct(
        private ViewEngineInterface $view,
    ) {}

    public static function fields(): FieldsBuilder
    {
        $builder = new FieldsBuilder('features');

        $builder
            ->addText('title', ['label' => 'Section Title'])
            ->addTextarea('description', ['label' => 'Section Description'])
            ->addRepeater('features', ['label' => 'Features', 'layout' => 'block'])
                ->addImage('icon', ['label' => 'Icon'])
                ->addText('title', ['label' => 'Feature Title'])
                ->addTextarea('description', ['label' => 'Feature Description'])
                ->addLink('link', ['label' => 'Link'])
            ->endRepeater()
            ->addSelect('columns', [
                'label' => 'Columns',
                'choices' => [
                    '2' => '2 Columns',
                    '3' => '3 Columns',
                    '4' => '4 Columns',
                ],
                'default_value' => '3',
            ]);

        return $builder;
    }

    public function compose(array $block, array $fields): array
    {
        return [
            'title' => $fields['title'] ?? '',
            'description' => $fields['description'] ?? '',
            'features' => $fields['features'] ?? [],
            'columns' => $fields['columns'] ?? '3',
        ];
    }

    public function render(array $context, bool $isPreview = false): string
    {
        return $this->view->render('blocks/features', $context);
    }
}
```

## Conditional Fields

```php
public static function fields(): FieldsBuilder
{
    $builder = new FieldsBuilder('cta');

    $builder
        ->addText('title')
        ->addSelect('button_type', [
            'choices' => [
                'link' => 'Link',
                'download' => 'Download',
                'modal' => 'Modal',
            ],
        ])
        ->addLink('link')
            ->conditional('button_type', '==', 'link')
        ->addFile('file')
            ->conditional('button_type', '==', 'download')
        ->addText('modal_id')
            ->conditional('button_type', '==', 'modal');

    return $builder;
}
```

## Tabs and Groups

```php
public static function fields(): FieldsBuilder
{
    $builder = new FieldsBuilder('card');

    $builder
        ->addTab('Content')
            ->addText('title')
            ->addWysiwyg('content')
            ->addImage('image')

        ->addTab('Settings')
            ->addSelect('style', [
                'choices' => ['default', 'featured', 'minimal'],
            ])
            ->addColorPicker('background_color')
            ->addTrueFalse('show_shadow')

        ->addTab('Link')
            ->addLink('link');

    return $builder;
}
```

## Field Validation

The `ValidatesFields` trait of the framework adds optional field validation and sanitization to your `compose()` method.

### Using the Trait

```php
<?php

namespace App\Blocks\Hero;

use Studiometa\Foehn\Attributes\AsAcfBlock;
use Studiometa\Foehn\Blocks\Concerns\ValidatesFields;
use Studiometa\Foehn\Contracts\AcfBlockInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use StoutLogic\AcfBuilder\FieldsBuilder;

#[AsAcfBlock(name: 'hero', title: 'Hero Banner')]
final readonly class HeroBlock implements AcfBlockInterface
{
    use ValidatesFields;

    public function __construct(
        private ViewEngineInterface $view,
    ) {}

    public static function fields(): FieldsBuilder
    {
        return (new FieldsBuilder('hero'))
            ->addText('title')
            ->addWysiwyg('content')
            ->addNumber('count');
    }

    public function compose(array $block, array $fields): array
    {
        // Validate required fields (throws InvalidArgumentException if missing)
        $this->validateRequired($fields, ['title']);

        // Sanitize individual fields
        return [
            'title' => $this->sanitizeField($fields['title'], 'string'),
            'content' => $this->sanitizeField($fields['content'] ?? '', 'html'),
            'count' => $this->sanitizeField($fields['count'] ?? 0, 'int'),
        ];
    }

    public function render(array $context, bool $isPreview = false): string
    {
        return $this->view->render('blocks/hero', $context);
    }
}
```

### Schema-Based Validation

For more complex validation, use `validateFields()` with a schema:

```php
public function compose(array $block, array $fields): array
{
    return $this->validateFields($fields, [
        'title' => ['type' => 'string', 'required' => true],
        'content' => ['type' => 'html', 'default' => ''],
        'count' => ['type' => 'int', 'default' => 0],
        'email' => ['type' => 'email'],
        'link' => ['type' => 'url'],
        'items' => ['type' => 'array', 'default' => []],
    ]);
}
```

### Available Methods

| Method                                             | Description                                     |
| -------------------------------------------------- | ----------------------------------------------- |
| `validateRequired(array $fields, array $required)` | Throws if required fields are missing or empty  |
| `validateType(mixed $value, string $type)`         | Returns `true` if value matches expected type   |
| `sanitizeField(mixed $value, string $type)`        | Coerces value to expected type                  |
| `validateFields(array $fields, array $schema)`     | Validates and sanitizes fields against a schema |

### Supported Types

| Type     | Description                                        |
| -------- | -------------------------------------------------- |
| `string` | Trimmed string                                     |
| `int`    | Integer (coerced from numeric strings)             |
| `float`  | Float (coerced from numeric values)                |
| `bool`   | Boolean (handles `'true'`, `'yes'`, `'1'`, `'on'`) |
| `array`  | Array                                              |
| `html`   | HTML content (sanitized via `wp_kses_post`)        |
| `email`  | Email address (sanitized)                          |
| `url`    | URL (sanitized via `esc_url_raw`)                  |

### Advanced Validation

For more advanced validation needs, consider using:

- [`webmozart/assert`](https://github.com/webmozarts/assert) - Simple assertions
- [`respect/validation`](https://github.com/Respect/Validation) - Fluent validation API (Zod-like)

```php
use Webmozart\Assert\Assert;

public function compose(array $block, array $fields): array
{
    Assert::stringNotEmpty($fields['title'] ?? '');
    Assert::nullOrInteger($fields['count'] ?? null);

    return $fields;
}
```

## Preview Mode

Handle preview mode differently:

```php
public function render(array $context, bool $isPreview = false): string
{
    if ($isPreview && empty($context['title'])) {
        return '<div class="acf-placeholder">Please add content</div>';
    }

    return $this->view->render('blocks/hero', $context);
}
```

## File Structure

Organize blocks with their templates:

```
app/Blocks/
├── Hero/
│   └── HeroBlock.php
├── Features/
│   └── FeaturesBlock.php
├── Testimonial/
│   └── TestimonialBlock.php
└── Cta/
    └── CtaBlock.php

templates/blocks/
├── hero.twig
├── features.twig
├── testimonial.twig
└── cta.twig
```

## Attribute Parameters

The parameters of `#[AsAcfBlock]` and their defaults are on the [API page](/api/as-acf-block#parameters).

## See Also

- [ACF Flexible Content](./acf-flexible-content): an ACF block is also a layout of flexible content fields
- [Native Blocks](./native-blocks)
- [Block Patterns](./block-patterns)
- [API Reference: #[AsAcfBlock]](/api/as-acf-block)
- [API Reference: AcfBlockInterface](/api/acf-block-interface)
