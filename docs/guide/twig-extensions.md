# Twig Extensions

A template needs a helper that Twig does not have: a price format, a phone number, a URL of the theme. In plain Timber, you add it with the `timber/twig` filter, in a file that grows with each helper.

In Føhn, a Twig extension is a class. It extends `Twig\Extension\AbstractExtension` and has the `#[AsTwigExtension]` attribute. Discovery adds it to the Twig environment of Timber, and the container builds it, so it can receive services in its constructor. Føhn also adds its own [built-in extensions](#built-in-extensions).

## Creating an Extension

Create a class that extends `Twig\Extension\AbstractExtension` and mark it with `#[AsTwigExtension]`:

```php
<?php

namespace App\Twig;

use Studiometa\Foehn\Attributes\AsTwigExtension;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use Twig\TwigFilter;

#[AsTwigExtension]
final class MyExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('hello', fn(string $name) => "Hello, {$name}!"),
        ];
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('reverse', fn(string $text) => strrev($text)),
        ];
    }
}
```

Use in templates:

```twig
{{ hello('World') }}        {# Hello, World! #}
{{ 'Foehn' | reverse }}     {# nheOf #}
```

## Adding Functions

Functions are called with <code v-pre>{{ function_name(args) }}</code>:

```php
public function getFunctions(): array
{
    return [
        new TwigFunction('sprite_icon', [$this, 'renderSpriteIcon'], ['is_safe' => ['html']]),
        new TwigFunction('site_url', fn() => home_url()),
        new TwigFunction('current_year', fn() => date('Y')),
    ];
}

public function renderSpriteIcon(string $name, string $class = ''): string
{
    return sprintf(
        '<svg class="icon icon-%s %s"><use href="#icon-%s"></use></svg>',
        esc_attr($name),
        esc_attr($class),
        esc_attr($name)
    );
}
```

Do not use the name of a built-in function, such as `icon`: see [Built-in Extensions](#built-in-extensions).

::: tip is_safe option
Use `'is_safe' => ['html']` when your function returns HTML that should not be escaped.
:::

## Adding Filters

Filters transform values with <code v-pre>{{ value | filter_name }}</code>:

```php
public function getFilters(): array
{
    return [
        new TwigFilter('excerpt', [$this, 'excerpt']),
        new TwigFilter('phone_link', [$this, 'phoneLink'], ['is_safe' => ['html']]),
        new TwigFilter('reading_time', [$this, 'readingTime']),
    ];
}

public function excerpt(string $text, int $length = 150): string
{
    $text = strip_tags($text);

    if (mb_strlen($text) <= $length) {
        return $text;
    }

    return mb_substr($text, 0, $length) . '…';
}

public function phoneLink(string $phone): string
{
    $clean = preg_replace('/[^0-9+]/', '', $phone);

    return sprintf('<a href="tel:%s">%s</a>', $clean, $phone);
}

public function readingTime(string $content): int
{
    $wordCount = str_word_count(strip_tags($content));

    return max(1, (int) ceil($wordCount / 200));
}
```

Usage:

```twig
<p>{{ post.content | excerpt(200) }}</p>
<p>{{ '+33 1 23 45 67 89' | phone_link }}</p>
<span>{{ post.content | reading_time }} min read</span>
```

## Dependency Injection

Extensions are resolved through the DI container:

```php
<?php

namespace App\Twig;

use App\Services\PriceFormatter;
use App\Services\ImageService;
use Studiometa\Foehn\Attributes\AsTwigExtension;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

#[AsTwigExtension]
final class ShopExtension extends AbstractExtension
{
    public function __construct(
        private readonly PriceFormatter $priceFormatter,
        private readonly ImageService $imageService,
    ) {}

    public function getFilters(): array
    {
        return [
            new TwigFilter('price', [$this->priceFormatter, 'format']),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('optimized_image', [$this->imageService, 'getOptimized']),
        ];
    }
}
```

## Priority

Control the order extensions are loaded with the `priority` parameter:

```php
#[AsTwigExtension(priority: 5)]
final class CoreExtension extends AbstractExtension
{
    // Loads first (lower priority = earlier)
}

#[AsTwigExtension(priority: 20)]
final class OverrideExtension extends AbstractExtension
{
    // Loads later, can override earlier definitions
}
```

## Project Structure

Organize your extensions by domain:

```
app/
└── Twig/
    ├── CoreExtension.php       # Basic utilities (icons, dates, etc.)
    ├── TextExtension.php       # Text manipulation filters
    ├── MediaExtension.php      # Image/video helpers
    └── ShopExtension.php       # E-commerce specific
```

## Built-in Extensions

Føhn includes useful extensions out of the box:

### TwigToolkitExtension

Føhn bundles [`studiometa/twig-toolkit`](https://github.com/studiometa/twig-toolkit) which provides essential helpers for HTML generation:

```twig
{# Conditional CSS classes #}
<div class="{{ html_classes([
    'card',
    {'card--featured': post.is_featured},
    {'card--large': size == 'large'}
]) }}">

{# Conditional inline styles #}
<div style="{{ html_styles({
    'color': text_color,
    'background': bg_color ?? false,
}) }}">

{# Render multiple attributes #}
<button {{ html_attributes({
    'class': 'btn',
    'disabled': is_disabled,
    'data-id': item.id,
}) }}>
```

The `{% html_element %}` tag allows dynamic element rendering:

```twig
{% html_element tag|default('div') with { class: 'wrapper' } %}
    Content here
{% end_html_element %}
```

| Helper                                                 | Description                                                                                                       |
| ------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------- |
| `html_classes()`                                       | Build a class attribute conditionally                                                                             |
| `html_styles()`                                        | Build a style attribute conditionally                                                                             |
| `html_attributes()`                                    | Print several HTML attributes                                                                                     |
| `merge_html_attributes(attributes, default, required)` | Merge attribute arrays: `default` applies when a key is missing, `required` always applies and cannot be replaced |
| `twig_toolkit_url(url)`                                | Parse a URL into an object (`spatie/url`) that you change, such as `twig_toolkit_url(url).withQuery(...)`         |
| `twig_toolkit_without('key', …)` (filter)              | The array without the keys you name                                                                               |
| `{% html_element %}`                                   | Dynamic element tag with attributes                                                                               |

### InteractivityExtension

Helpers for WordPress Interactivity API:

```twig
<div
    {{ wp_interactive('theme/counter') }}
    {{ wp_context({ count: 0 }) }}
>
    <span {{ wp_text('context.count') }}>0</span>
    <button {{ wp_on('click', 'actions.increment') }}>+</button>
</div>
```

Available functions:

| Function         | Description                               |
| ---------------- | ----------------------------------------- |
| `wp_interactive` | Generate `data-wp-interactive` attribute  |
| `wp_context`     | Generate `data-wp-context` with JSON      |
| `wp_directive`   | Generate any `data-wp-*` directive        |
| `wp_bind`        | Generate `data-wp-bind--{attr}` directive |
| `wp_on`          | Generate `data-wp-on--{event}` directive  |
| `wp_class`       | Generate `data-wp-class--{class}`         |
| `wp_text`        | Generate `data-wp-text` directive         |

`wp_context` is also a filter. The filter gives the JSON only, without the attribute name: <code v-pre>data-wp-context='{{ context|wp_context }}'</code>.

### BlockEditorExtension

Functions for a block drawn on the block editor canvas. See [Block Editor: the canvas](./block-editor#the-canvas).

```twig
{% if title or is_block_editor() %}
  <h2 {{ block_editable('title') }}>{{ title }}</h2>
{% endif %}
```

| Function                    | Description                                                                      |
| --------------------------- | -------------------------------------------------------------------------------- |
| `block_editable(attribute)` | Marks the element the editor turns into the in-place editor of a block attribute |
| `is_block_editor()`         | Whether the block renders for the editor canvas                                  |

Both print nothing and return false on the site.

### VideoEmbedExtension

Video URL utilities. Each helper is a filter and also a function with the same name: `video_embed(url, options)`, `video_id(url)`, `video_platform(url)` and `video_is_supported(url)`.

```twig
{# Convert watch URL to embed URL #}
{{ 'https://youtube.com/watch?v=dQw4w9WgXcQ' | video_embed }}
{# https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ #}

{# Use the youtube.com domain #}
{{ 'https://youtube.com/watch?v=dQw4w9WgXcQ' | video_embed({ nocookie: false }) }}
{# https://www.youtube.com/embed/dQw4w9WgXcQ #}

{# Extract video ID #}
{{ 'https://vimeo.com/123456789' | video_id }}
{# 123456789 #}

{# Detect platform #}
{{ 'https://youtu.be/dQw4w9WgXcQ' | video_platform }}
{# youtube #}

{# Check if URL is supported #}
{% if url | video_is_supported %}
    <iframe src="{{ url | video_embed }}"></iframe>
{% endif %}
```

A YouTube URL must contain a video ID of 11 characters. Other URLs give `null`. By default, `video_embed` gives a `youtube-nocookie.com` URL.

### ImageExtension

`image_url()` gives the URL of an image at a size, from the configured image transformer. With no transformer, or for a type the transformer does not support (an SVG or a GIF, for example), it gives the source URL:

```twig
<img src="{{ image_url(post.thumbnail, { w: 400, h: 267, fit: 'crop' }) }}" alt="" />
```

`image_sources()` gives `src`, `srcset` and `sizes` for an eager image, and `figure_glide_attr()` gives the attributes that mount `FigureGlide` of `@studiometa/ui` on a `Figure`. See [Responsive images with Figure](/guide/images#responsive-images-with-figure).

### IconExtension

`icon()` prints a registered SVG icon with `wp_get_icon()` (WordPress 7.1). A name without a collection is an icon of the theme, from `assets/icons/`:

```twig
{{ icon('arrow-right', { size: 16, class: 'button__icon' }) }}
{{ icon('core/search', { label: 'Search' }) }}
```

See [SVG Icons](/guide/svg-icons).

### BreadcrumbsExtension

`breadcrumbs()` gives the breadcrumb trail of the current request as a list of items, each with a `label` and a `url`. The current page, the last item, has no URL. You write the markup:

```twig
{% set items = breadcrumbs() %}
{% if items %}
    <nav aria-label="Breadcrumb">
        <ol>
            {% for item in items %}
                <li>
                    {% if item.url %}
                        <a href="{{ item.url }}">{{ item.label }}</a>
                    {% else %}
                        <span aria-current="page">{{ item.label }}</span>
                    {% endif %}
                </li>
            {% endfor %}
        </ol>
    </nav>
{% endif %}
```

The items come from Rank Math. The list is empty when Rank Math or its breadcrumbs are off. See [Rank Math](/guide/rank-math#breadcrumbs).

### LanguagesExtension

`languages()` gives the language switcher of the current page: one item for each language, with its `code`, `name`, `url`, and whether it is `current` and `translated`. The `url` is the same page in the language: the translation of a post or a term, or the archive, the search or the front page of the language. A language without a translation has `translated` false and links to its home page. You write the markup. This one hides a language without a translation:

```twig
{% for item in languages()|filter(item => item.current or item.translated) %}
    <a href="{{ item.url }}" hreflang="{{ item.code }}"{% if item.current %} aria-current="true"{% endif %}>{{ item.name }}</a>
{% endfor %}
```

The list is empty on a site with one language. See [Multilingual](/guide/multilingual#language-switcher).

### FacetExtension

`facet()` gives the options of a taxonomy filter, with the number of results for each term:

```twig
{% for option in facet('project_category') %}
    {{ option.term.name }}
    {% if option.count is not null %}({{ option.count }}){% endif %}
{% endfor %}
```

See [Query Filters](/guide/query-filters).

### SectionExtension

`foehn_section()` declares a part of the page that a request can render alone. `foehn_section_url(selection, targetUrl = null)` gives the URL of that request. `selection` is one section name, or several names separated by commas (`'list,count'`). Without `targetUrl`, the URL is the current request:

```twig
{{ foehn_section('archive-results', { posts }) }}
```

`foehn_section_params(selection)` gives the `params` option of a `Fetch` link or form, `{"foehn_sections":"…"}`. Use it on an element with `history`: a `src` built from the destination makes back and forward load the wrong page.

See [Section Rendering](/guide/section-rendering).

### PaginationExtension

`foehn_pagination(query = null, mid_size = 2, end_size = 1, page_parameter = null, base_url = null)` gives the `Pagination` of the main query, or of a `WP_Query` or Timber `PostQuery`:

```twig
{% set pagination = foehn_pagination() %}
{% set pagination = foehn_pagination(projects, mid_size: 1) %}
```

See [Pagination](/guide/pagination).

### QueryExtension

Helpers for URL query manipulation, useful for building filter UIs:

```twig
{# Reading parameters #}
{{ query_get('category') }}
{{ query_get('page', 1) }}              {# with default #}
{{ query_has('category') }}
{{ query_contains('tags', 'php') }}     {# value in array #}
{{ query_all() }}                       {# all params #}

{# Building URLs #}
{{ query_url({category: 'news'}) }}
{{ query_url_without('category') }}
{{ query_url_toggle('tags', 'php') }}   {# add/remove value #}
{{ query_url_clear() }}

{# Form helper #}
{{ query_hidden_inputs() | raw }}
{{ query_hidden_inputs(exclude=['s']) | raw }}
```

| Function              | Description                               |
| --------------------- | ----------------------------------------- |
| `query_get`           | Get parameter value with optional default |
| `query_has`           | Check if parameter exists                 |
| `query_contains`      | Check if value is in array parameter      |
| `query_all`           | Get all non-empty parameters              |
| `query_url`           | Build URL with modified parameters        |
| `query_url_without`   | Build URL without specified parameters    |
| `query_url_toggle`    | Toggle a value in a parameter             |
| `query_url_clear`     | Build URL without any parameters          |
| `query_hidden_inputs` | Generate hidden inputs for forms          |

See the [Query Filters Guide](/guide/query-filters) for complete examples.

### BlockMarkupExtension

Helpers for generating WordPress block comment syntax used in patterns and templates:

```twig
{# Opening and closing comments #}
{{ wp_block_start('heading', { level: 2 }) }}
<h2 class="wp-block-heading">Title</h2>
{{ wp_block_end('heading') }}

{# Or complete block in one call #}
{{ wp_block('paragraph', { align: 'center' }, '<p>Centered text</p>') }}

{# Nested blocks #}
{{ wp_block_start('group', { layout: { type: 'constrained' } }) }}
<div class="wp-block-group">
    {{ wp_block('heading', {}, '<h2>Section</h2>') }}
    {{ wp_block('paragraph', {}, '<p>Content here</p>') }}
</div>
{{ wp_block_end('group') }}
```

| Function         | Description                    |
| ---------------- | ------------------------------ |
| `wp_block_start` | Generate opening block comment |
| `wp_block_end`   | Generate closing block comment |
| `wp_block`       | Generate complete block markup |

## Complete Example

```php
<?php

namespace App\Twig;

use Studiometa\Foehn\Attributes\AsTwigExtension;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

#[AsTwigExtension]
final class ThemeExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            // SVG sprite helper (the built-in icon() prints registered icons)
            new TwigFunction('sprite_icon', [$this, 'spriteIcon'], ['is_safe' => ['html']]),

            // Asset URL helper
            new TwigFunction('asset', [$this, 'asset']),

            // Check if current page
            new TwigFunction('is_current', [$this, 'isCurrent']),
        ];
    }

    public function getFilters(): array
    {
        return [
            // Format phone numbers
            new TwigFilter('phone', [$this, 'formatPhone']),

            // Truncate text
            new TwigFilter('truncate', [$this, 'truncate']),

            // Format file size
            new TwigFilter('filesize', [$this, 'formatFilesize']),
        ];
    }

    public function spriteIcon(string $name, array $attrs = []): string
    {
        $class = 'icon icon-' . $name;

        if (isset($attrs['class'])) {
            $class .= ' ' . $attrs['class'];
            unset($attrs['class']);
        }

        $attrStr = '';

        foreach ($attrs as $key => $value) {
            $attrStr .= sprintf(' %s="%s"', $key, esc_attr($value));
        }

        return sprintf(
            '<svg class="%s"%s><use href="%s/dist/icons.svg#%s"></use></svg>',
            esc_attr($class),
            $attrStr,
            get_template_directory_uri(),
            esc_attr($name)
        );
    }

    public function asset(string $path): string
    {
        return get_template_directory_uri() . '/dist/' . ltrim($path, '/');
    }

    public function isCurrent(string $url): bool
    {
        $current = trailingslashit($_SERVER['REQUEST_URI'] ?? '');
        $check = trailingslashit(wp_parse_url($url, PHP_URL_PATH) ?? '');

        return $current === $check;
    }

    public function formatPhone(string $phone): string
    {
        // Format French phone: 0612345678 → 06 12 34 56 78
        $clean = preg_replace('/[^0-9]/', '', $phone);

        if (strlen($clean) === 10) {
            return implode(' ', str_split($clean, 2));
        }

        return $phone;
    }

    public function truncate(string $text, int $length = 100, string $suffix = '…'): string
    {
        $text = strip_tags($text);

        if (mb_strlen($text) <= $length) {
            return $text;
        }

        return mb_substr($text, 0, $length) . $suffix;
    }

    public function formatFilesize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;

        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 1) . ' ' . $units[$i];
    }
}
```

Usage in templates:

```twig
{# Icons of a sprite #}
{{ sprite_icon('arrow-right') }}
{{ sprite_icon('menu', { class: 'w-6 h-6', 'aria-hidden': 'true' }) }}

{# Assets #}
<img src="{{ asset('images/logo.svg') }}" alt="Logo">

{# Navigation #}
<a href="/" class="{{ is_current('/') ? 'active' : '' }}">Home</a>

{# Filters #}
<a href="tel:{{ phone | phone }}">{{ phone | phone }}</a>
<p>{{ post.content | truncate(200) }}</p>
<span>{{ attachment.filesize | filesize }}</span>
```

## See Also

- [API Reference: #[AsTwigExtension]](/api/as-twig-extension)
- [Timber Documentation](https://timber.github.io/docs/v2/)
- [Twig Documentation](https://twig.symfony.com/doc/3.x/)
