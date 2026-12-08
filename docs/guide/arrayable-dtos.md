# Arrayable DTOs

A `compose()` method that returns a plain array gives no autocompletion, and a typo in a key shows only as an empty value in the template. A DTO (data transfer object) is a small class with typed properties: the editor completes its properties, and the analyser finds a wrong type.

A `compose()` method can return an object that implements `Arrayable` in place of an array. The framework calls its `toArray()` before the template renders. The `HasToArray` trait writes `toArray()` for you: it turns the camelCase properties into snake_case keys.

## Overview

**Before (plain array):**

```php
public function compose(array $block, array $fields): array
{
    return [
        'title' => $fields['title'] ?? '',
        'background_image' => ImageData::fromAttachmentId($fields['background']?->ID),
        'cta_link' => LinkData::fromAcf($fields['cta'] ?? null),
    ];
}
```

**After (typed DTO):**

```php
public function compose(array $block, array $fields): HeroContext
{
    return new HeroContext(
        title: $fields['title'] ?? '',
        backgroundImage: ImageData::fromAttachmentId($fields['background']?->ID),
        ctaLink: LinkData::fromAcf($fields['cta'] ?? null),
    );
}
```

The two approaches do not give the same template context. With the DTO, `HasToArray` turns the nested `ImageData` and `LinkData` into arrays. With the plain array, `background_image` and `cta_link` stay objects: Twig reads their properties all the same (`background_image.src`), but a `|json_encode` or an array test sees objects.

## Creating a DTO

Implement `Arrayable` and use the `HasToArray` trait:

```php
<?php

namespace App\Data;

use Studiometa\Foehn\Concerns\HasToArray;
use Studiometa\Foehn\Contracts\Arrayable;
use Studiometa\Foehn\Data\ImageData;
use Studiometa\Foehn\Data\LinkData;

final readonly class HeroContext implements Arrayable
{
    use HasToArray;

    public function __construct(
        public string $title,
        public ?ImageData $backgroundImage = null,
        public ?LinkData $ctaLink = null,
        public string $height = 'medium',
    ) {}
}
```

### How HasToArray Works

The `HasToArray` trait uses reflection to:

1. Read all **public instance properties**
2. Convert **camelCase** property names to **snake_case** keys
3. Call `toArray()` on nested `Arrayable` properties, and on the `Arrayable` items of an array property (one level of the array only)
4. Skip uninitialized and static properties

```php
$context = new HeroContext(
    title: 'Welcome',
    backgroundImage: new ImageData(id: 1, src: '/img.jpg'),
    ctaLink: new LinkData(url: '/about', title: 'Learn more'),
);

$context->toArray();
// [
//     'title' => 'Welcome',
//     'background_image' => ['id' => 1, 'src' => '/img.jpg', 'alt' => '', 'width' => null, 'height' => null],
//     'cta_link' => ['url' => '/about', 'title' => 'Learn more', 'target' => ''],
//     'height' => 'medium',
// ]
```

### Customizing Key Mapping

Override `propertyToKey()` to change the mapping strategy:

```php
final readonly class MyContext implements Arrayable
{
    use HasToArray;

    // Keep camelCase keys instead of snake_case
    protected function propertyToKey(string $name): string
    {
        return $name;
    }
}
```

## Using in Blocks

All `compose()` methods on `AcfBlockInterface`, `BlockInterface`, and `BlockPatternInterface` accept either `array` or `Arrayable` as return type.

### ACF Block

```php
use Studiometa\Foehn\Attributes\AsAcfBlock;
use Studiometa\Foehn\Contracts\AcfBlockInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use StoutLogic\AcfBuilder\FieldsBuilder;

#[AsAcfBlock(name: 'hero', title: 'Hero Banner')]
final readonly class HeroBlock implements AcfBlockInterface
{
    public function __construct(
        private ViewEngineInterface $view,
    ) {}

    public static function fields(): FieldsBuilder
    {
        return (new FieldsBuilder('hero'))
            ->addText('title')
            ->addImage('background')
            ->addLink('cta');
    }

    public function compose(array $block, array $fields): HeroContext
    {
        return new HeroContext(
            title: $fields['title'] ?? '',
            backgroundImage: ImageData::fromAttachmentId($fields['background']?->ID),
            ctaLink: LinkData::fromAcf($fields['cta'] ?? null),
        );
    }

    public function render(array $context, bool $isPreview = false): string
    {
        return $this->view->render('blocks/hero', $context);
    }
}
```

### Block Pattern

```php
use Studiometa\Foehn\Attributes\AsBlockPattern;
use Studiometa\Foehn\Contracts\BlockPatternInterface;
use Studiometa\Foehn\Models\Post;

#[AsBlockPattern(name: 'theme/featured', title: 'Featured Section')]
final class FeaturedPattern implements BlockPatternInterface
{
    public function compose(): FeaturedContext
    {
        return new FeaturedContext(
            posts: Post::query()->limit(3)->get(),
        );
    }
}
```

## Built-in DTOs

Føhn provides DTOs for common ACF field patterns:

### LinkData

Matches ACF link fields (return_format: array).

```php
use Studiometa\Foehn\Data\LinkData;

// From ACF link field
$link = LinkData::fromAcf($fields['cta']);
// → LinkData { url: '...', title: '...', target: '' }

// Manual construction
$link = new LinkData(url: '/about', title: 'About Us', target: '_blank');

// Access properties
$link->url;    // string
$link->title;  // string
$link->target; // string

// Convert to array
$link->toArray();
// ['url' => '/about', 'title' => 'About Us', 'target' => '_blank']
```

Returns `null` if the ACF field is empty or null.

### ImageData

Builds an image from an attachment ID. In an ACF block, with the default `AcfConfig(transformFields: true)`, an image field is a `Timber\Image`, not an ID: pass its `ID`, as `$fields['background']?->ID`. `fromAttachmentId()` takes `?int`, so passing the object throws a `TypeError`.

```php
use Studiometa\Foehn\Data\ImageData;

// From WordPress attachment ID
$image = ImageData::fromAttachmentId($fields['background']?->ID, 'large');
// → ImageData { id: 42, src: 'https://...', alt: '...', width: 1920, height: 1080 }

// Manual construction
$image = new ImageData(id: 42, src: '/img.jpg', alt: 'Photo', width: 800, height: 600);

// Access properties
$image->id;     // int
$image->src;    // string
$image->alt;    // string
$image->width;  // ?int
$image->height; // ?int
```

Returns `null` if the ID is invalid or the attachment doesn't exist.

### SpacingData

Matches fields produced by `SpacingBuilder`.

```php
use Studiometa\Foehn\Data\SpacingData;

// From the group that holds the fragment: addGroup('spacing')->addFields(new SpacingBuilder())
$spacing = SpacingData::fromAcf($fields['spacing'] ?? null);
// → SpacingData { top: 'large', bottom: 'medium' }

// Manual construction
$spacing = new SpacingData(top: 'large', bottom: 'small');

// Access properties
$spacing->top;    // string (default: 'medium')
$spacing->bottom; // string (default: 'medium')
```

## In Twig Templates

DTO properties are available as snake_case keys:

```twig
{# blocks/hero.twig #}
<section class="hero hero--{{ height }}">
    {% if background_image %}
        <img
            src="{{ background_image.src }}"
            alt="{{ background_image.alt }}"
            {% if background_image.width %}width="{{ background_image.width }}"{% endif %}
            {% if background_image.height %}height="{{ background_image.height }}"{% endif %}
        >
    {% endif %}

    <h1>{{ title }}</h1>

    {% if cta_link %}
        <a href="{{ cta_link.url }}" target="{{ cta_link.target }}">
            {{ cta_link.title }}
        </a>
    {% endif %}
</section>
```

## Related

- [ACF Blocks](/guide/acf-blocks) — Using DTOs in ACF blocks
- [Block Patterns](/guide/block-patterns) — Using DTOs in block patterns
- [Field Fragments](/guide/field-fragments) — ACF field builder helpers
