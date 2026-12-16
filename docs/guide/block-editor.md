# Block Editor

Every `#[AsBlock]` class is authorable in the block editor with no JavaScript and no build step: write a PHP class and a Twig template, and Føhn derives the sidebar controls from them, and draws the block in the editor from its own Twig template, editable in place.

## The model

A Foehn block already declares an attribute schema in `attributes()` and renders itself server-side through `render()` and `compose()`. That schema is the only input the block editor needs.

Føhn ships one generic script — the registrar — that reads the schema of every discovered block and, for each one, registers an `edit` component built from the schema alone: a sidebar field per attribute, and a canvas drawn from the block's own `render_callback`. There is no per-block script to write, no `edit.js`, and nothing to compile.

```php
#[AsBlock(
    name: 'theme/alert',
    title: 'Alert',
    category: 'widgets',
    icon: 'warning',
)]
final readonly class AlertBlock implements BlockInterface
{
    public static function attributes(): array
    {
        return [
            'type' => ['type' => 'string', 'default' => 'info'],
            'message' => ['type' => 'string', 'default' => ''],
        ];
    }

    // compose() and render() as usual
}
```

This class alone is enough to get a working sidebar with two fields, `type` and `message`, and a canvas that shows the real Twig output. Nothing else needs to change.

## Core's default styles win on load order

WordPress prints the styles it derives from `theme.json` **inline, and after** the theme's enqueued stylesheet. Later and equal specificity means core wins.

With no `theme.json`, those are core's own defaults — including `body { padding: 0 }`, which silently flattens a gutter the theme's stylesheet sets. The symptom is a theme rule struck through in the inspector by an inline sheet the theme never enqueued, which reads as a broken stylesheet rather than a cascade conflict.

`Hooks\Cleanup\DisableGlobalStyles` removes them. The starter enables it, because it ships no `theme.json`; drop it from `foehn.config.php` if you adopt `theme.json` presets for colours, typography, spacing or duotone filters.

## Responsive and state styles

WordPress 7.1 lets editors set block styles per viewport and per state (`:hover`, `:focus`, ...), in the block inspector and in Global Styles. When the theme's stylesheet owns these styles, add `Hooks\Cleanup\DisableStyleStatesEditing` to the `hooks` of `foehn.config.php`. It sets two editor settings to `false` through the `block_editor_settings_all` filter:

| Setting                     | Removes                                                                                                    |
| --------------------------- | ---------------------------------------------------------------------------------------------------------- |
| `responsiveEditingEnabled`  | The responsive styles toggle of the View menu, and the Viewport group of the Global Styles States dropdown |
| `blockStatesEditingEnabled` | The state dropdown of the block inspector, and the pseudo-state options of Global Styles                   |

Styles that are already saved still render on the front end. Before WordPress 7.1 the hook has no effect.

## Controls

The control for an attribute is derived from its `type`, with an optional `control` override for cases the type alone cannot express:

| Schema                                                        | Control        | Component                                |
| ------------------------------------------------------------- | -------------- | ---------------------------------------- |
| `'type' => 'string'`                                          | `text`         | `TextControl`                            |
| `'type' => 'string', 'options' => [...]` or `'enum' => [...]` | `select`       | `SelectControl`                          |
| `'type' => 'boolean'`                                         | `toggle`       | `ToggleControl`                          |
| `'type' => 'number'` or `'type' => 'integer'`                 | `number`       | `TextControl` (`type="number"`)          |
| `'type' => 'string', 'control' => 'textarea'`                 | `textarea`     | `TextareaControl`                        |
| `'type' => 'string', 'control' => 'richtext'`                 | `richtext`     | `RichText`, [on the canvas](#the-canvas) |
| `'type' => 'integer', 'control' => 'image'`                   | `image`        | `MediaUpload`                            |
| `'type' => 'array', 'control' => 'gallery'`                   | `gallery`      | `MediaUpload` (`multiple`)               |
| `'type' => 'integer', 'control' => 'file'`                    | `file`         | `MediaUpload` (any type)                 |
| `'type' => 'array', 'control' => 'posts'`                     | `posts`        | `ComboboxControl` + core-data            |
| `'type' => 'integer', 'control' => 'headingLevel'`            | `headingLevel` | `SelectControl` (H1 to H6)               |

A string or number attribute gets a control from `type` alone; nothing else is required. `number` and `integer` share the same component, but the declared type still matters: an `integer` field rounds its value before calling `setAttributes`, because WordPress rejects a float against an `integer` schema and silently falls back to the default.

An attribute of a type with no derived control — `array`, `object`, or no `type` at all — gets no sidebar field. It still exists in the schema and reaches the template; it is simply not editable from the sidebar, which is the right outcome for data a block computes or receives from elsewhere rather than data an author sets.

`headingLevel` is a select of the levels 1 to 6. `options` or `enum` can restrict them, for example `'enum' => [2, 3]`. The [pre-publish checks](#accessibility-checks-before-publication) read the attribute as the level of a heading the block renders.

`gallery`, `file`, `posts` and `headingLevel` are never derived from a type: an `array` says nothing about whether it holds attachment ids or post ids, so each has to be asked for by name.

`gallery` and `posts` store a list, so declare them as arrays — `['type' => 'array', 'items' => ['type' => 'integer'], 'default' => []]`. Declared as a scalar, WordPress validates every selection but the first away, and debug mode warns about it.

`posts` is the one control with no core equivalent. It stores post ids **in the order the author arranged them**, offers move-up and move-down, and searches across the post types `postTypes` names — or every viewable type when it names none.

Eight keys beyond the WordPress ones (`type`, `default`, `enum`, ...) describe how the attribute shows up in the sidebar:

| Key            | Default                                         | Description                                                                                                                                                                                                                                                                                                         |
| -------------- | ----------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `control`      | Derived from `type`                             | Explicit control name: `text`, `textarea`, `richtext`, `toggle`, `number`, `select`, `image`, `gallery`, `file`, `posts`, `headingLevel`. Overrides the type-derived choice. An unsupported value falls back to the type-derived control and logs a warning in debug mode, rather than silently dropping the field. |
| `label`        | The humanized key: `ctaLabel` gives "Cta label" | Field label in the sidebar.                                                                                                                                                                                                                                                                                         |
| `help`         | None                                            | Help text shown under the field.                                                                                                                                                                                                                                                                                    |
| `placeholder`  | The label                                       | Text an empty [in-place field](#the-canvas) shows.                                                                                                                                                                                                                                                                  |
| `options`      | None                                            | Choices for a `select` or `headingLevel` control: a list of raw values, a `value => label` map, or an already normalized list of `{label, value}` pairs.                                                                                                                                                            |
| `allowedTypes` | Images for `gallery`, any type for `file`       | Media types the `file` or `gallery` picker offers, as MIME types or top-level types — `['audio']`, `['image']`.                                                                                                                                                                                                     |
| `postTypes`    | Every viewable post type                        | Post types the `posts` control searches — `['termes', 'liens']`.                                                                                                                                                                                                                                                    |
| `translatable` | `true` for `text`, `textarea` and `richtext`    | Set `false` to keep a text attribute out of the translatable ones. `BlockAttributeSchema::translatableAttributes()` lists the translatable attributes with their format: `text`, or `html` for `richtext`. Never given to WordPress.                                                                                |

A string attribute without a `control` is a `text` control, so it is translatable by default, whatever it holds. Set `'translatable' => false` on the values that are not prose: URLs, anchors, ids, CSS values and icon names.

```php
'title' => ['type' => 'string'],                                   // translatable
'ctaUrl' => ['type' => 'string', 'translatable' => false],         // a URL, not prose
```

```php
public static function attributes(): array
{
    return [
        'variant' => [
            'type' => 'string',
            'default' => 'light',
            'control' => 'select',
            'options' => ['light' => 'Light', 'dark' => 'Dark'],
        ],
        'imageId' => [
            'type' => 'integer',
            'control' => 'image',
        ],
        'body' => [
            'type' => 'string',
            'control' => 'textarea',
            'label' => 'Body text',
            'help' => 'Shown below the title.',
        ],
    ];
}
```

These seven keys are stripped before the schema reaches WordPress: `register_block_type()` and `block.json` only ever see the attributes WordPress itself understands.

## Containers

A block accepts inner blocks as soon as one of three `#[AsBlock]` parameters is set — `allowedBlocks`, `innerBlocksTemplate`, or `innerBlocksTemplateLock`. Setting any of them turns the block into a container: the editor mounts the inner blocks where the template prints `content` (see [The canvas](#the-canvas)), and on the site the inner markup reaches the Twig template as `content`.

```php
#[AsBlock(
    name: 'theme/hero',
    title: 'Hero',
    category: 'theme',
    icon: 'cover-image',
    allowedBlocks: ['core/heading', 'core/paragraph', 'core/buttons'],
    innerBlocksTemplate: [
        ['core/heading', ['level' => 1, 'placeholder' => 'Hero title']],
        ['core/paragraph', ['placeholder' => 'Hero copy']],
    ],
    innerBlocksTemplateLock: 'insert',
)]
final readonly class HeroBlock implements BlockInterface
{
    public static function attributes(): array
    {
        return [
            'imageId' => ['type' => 'integer', 'control' => 'image', 'label' => 'Background image'],
            'align' => [
                'type' => 'string',
                'default' => 'left',
                'control' => 'select',
                'options' => ['left' => 'Left', 'center' => 'Center'],
            ],
        ];
    }

    public function compose(array $attributes, string $content, WP_Block $block): array
    {
        return [
            'imageId' => $attributes['imageId'],
            'align' => $attributes['align'],
            'content' => $content,
        ];
    }

    // render() as usual
}
```

```twig
{# templates/blocks/hero.twig #}
<section class="hero hero--{{ align }}" style="--hero-image: url('{{ get_image(imageId).src }}')">
    <div class="hero__content">{{ content|raw }}</div>
</section>
```

`imageId` and `align` still get sidebar controls, exactly as on a non-container block. `innerBlocksTemplateLock` accepts the same values as WordPress core's `templateLock`: `'all'` (no insert, move or remove), `'insert'` (no insert, but move and remove are allowed), `'contentOnly'`, or `false` to explicitly leave it unlocked.

`innerBlocksTemplate` and `innerBlocksTemplateLock` are editor-only: they configure the `InnerBlocks` component and never reach `block.json` or `register_block_type()`, unlike `allowedBlocks`, which WordPress also validates server-side.

## The canvas

The editor draws a Foehn block from its own Twig template, the same markup as the site, and makes it editable in place. **There is no preview to look at and a sidebar to type into: the author edits the block where it is shown.**

The registrar asks the `block-renderer` REST endpoint for the block's render with the `foehn_canvas` flag, and turns the HTML into editor elements. Two things in a template change in that render, and become live editor components:

- **`content`.** A container receives a marker as `content`. Where the template prints it, the editor mounts the block's inner blocks. When `content` is the only thing in an element, as in <code v-pre>&lt;div class="hero__content"&gt;{{ content|raw }}&lt;/div&gt;</code>, the inner blocks are the direct children of that element, exactly as a core container block holds them: a grid or a flex layout in the template applies to them unchanged. Print `content` once and do not change it with a filter: the editor mounts the inner blocks at the first marker only, and adds them at the end of the root element when it finds no marker. It warns in the console in both cases.
- **`block_editable()`.** An element marked with <code v-pre>{{ block_editable('&lt;attribute&gt;') }}</code> becomes a `RichText` bound to that attribute. The author clicks the heading and types. The attribute has no sidebar field any more.

```twig
{# templates/blocks/gallery.twig #}
<section class="gallery">
  {% if title or is_block_editor() %}
    <h2 {{ block_editable('title') }}>{{ title }}</h2>
  {% endif %}
  …
</section>
```

On the site, `block_editable()` prints nothing and `is_block_editor()` is false: the markup does not change. Use `is_block_editor()` to keep an empty editable element in the markup, so the author has a place to type.

The theme script runs on the canvas when the theme enqueues it on `enqueue_block_assets`, as the starter does. js-toolkit components mount by themselves, and mount again when the editor renders a block again, so a carousel or a video cover works as on the site. A component that hides content the author must edit, such as an accordion panel, must not mount in the editor: render the element without `data-component` and in its open state when `is_block_editor()` is true.

A string attribute edited in place stays plain text: no formatting, and the template prints it escaped, <code v-pre>{{ title }}</code>. Declare `'control' => 'richtext'` to let the author apply bold, italic and links. The value is then HTML, which the template prints with <code v-pre>{{ caption|e('wp_kses_post')|raw }}</code>. A `richtext` attribute that no element marks falls back to a textarea in the sidebar, so it is never out of reach.

The rest of the render follows the editor's rules for its own blocks:

- **The root element is the block.** When the template has one root element, it receives the block wrapper props (`useBlockProps`): the block toolbar, the selection outline and the block supports land on the template's own `<section>`, with no wrapper `<div>` around it. A template with several root nodes gets one wrapper.
- **The render is inert.** Links do not navigate, forms do not submit, scripts and `on*` attributes are dropped, and iframes do not take the clicks that select the block.
- **Images have a toolbar button.** Each `image` attribute adds a replace button to the block toolbar, as on core's image block. The sidebar control stays.
- **A change re-renders.** A sidebar change asks for a new render after a short pause. Typing in an editable element does not: `RichText` already shows the text.

On the front end, the block supports land on the same root element. Føhn adds what `get_block_wrapper_attributes()` would print to the first tag of the template: the `wp-block-<name>` class, the alignment, the custom class and the anchor, and the classes and inline styles of the colors, spacing, typography and border supports. The template keeps its own classes, and its own `style` comes first, so a support style wins. Core adds the layout and state classes, such as the `@mobile` styles of WordPress 7.1, to the same tag. Do not print these attributes in the template: they would appear twice. A template with several root nodes gets the supports on its first tag only, where the editor puts them on a wrapper around all the nodes.

Use inner blocks for free-form prose: several paragraphs, headings, lists and buttons, in an order the author chooses. Use `block_editable()` for text the template places itself: a section title, a caption, an item label. Use sidebar controls for the data around them: an image, a variant, a link target.

## Blocks are dynamic by construction

A Foehn block has no `save` parameter, and there is no static-block code path anywhere in the framework: `#[AsBlock]` carries no `save`, `BlockJsonGenerator` never emits one, and `BlockDiscovery` registers every block exclusively through `render_callback`. This is a guarantee, not an accident of the current implementation.

It is also what makes the rest of this page possible. The canvas can show the real markup because every block re-renders through PHP on every request, in the editor and on the front end alike. And because there is no serialized markup to keep in sync, a Twig template can be rewritten years from now — new markup, new class names, an entirely different structure — without invalidating a single piece of existing content. The post content stores attributes, not HTML.

Every Foehn block also gets `supports.html` set to `false` by default, for the same reason: "Edit as HTML" lets an author hand-edit the serialized block markup, which only makes sense for a block with real saved output to edit. A dynamic block has none, so the option can only ever produce an invalid block. An explicit `supports: ['html' => true]` on a block still wins if a project genuinely needs it.

## Allowed blocks

By default, the editor offers all the registered blocks. To offer only the blocks of the project and a few core blocks, write their lists in `allowed-blocks.config.php`: one list for all posts, and one list for each post type or page template that needs a different one.

```php
// app/allowed-blocks.config.php
use Studiometa\Foehn\Config\AllowedBlocksConfig;

$content = ['core/paragraph', 'core/heading', 'core/list', 'core/list-item', 'acf/*'];

return new AllowedBlocksConfig(
    blocks: $content,
    postTypes: ['product' => ['core/paragraph', 'acf/product-*']],
    templates: ['page-landing' => [...$content, 'core/columns', 'core/column']],
);
```

The editor of a post gets the list of its page template, else the list of its post type, else `blocks`. The most specific list **replaces** the others; it does not add to them. To extend a list, spread it into the other one, as `page-landing` does above.

- An entry is a block name, or a pattern with `*`. `acf/*` matches each registered ACF block, `core/*` each core block. A block that a plugin adds later matches the pattern with no change to the config.
- A template name is the file of the page template without `.php`, as in [`#[AsTemplateController]`](/guide/template-controllers#page-templates): `page-landing` for `page-landing.php`, `templates/landing` for `templates/landing.php`.
- The editor reads the template of the post when it loads. After a change of template in the **Template** panel, save the post and reload the editor to get the blocks of the new template.
- The lists apply to the editor of a post only. The site editor and the widgets screen keep all their blocks.
- An inner block must be in the list too: `core/columns` needs `core/column`, and `core/list` needs `core/list-item`. The `allowedBlocks` of a [container](#containers) still limits what goes in it.
- A block that is already in a post and is not in the list stays in the post. The inserter does not offer it again.

Føhn adds the list with the `allowed_block_types_all` filter, at priority 10. A project filter at a later priority gets the list and can change it. See [AllowedBlocksConfig](/api/allowed-blocks-config).

## Accessibility checks before publication

Føhn adds an **Accessibility** panel to the pre-publish sidebar of the editor. It helps contributors keep the content accessible (RGAA). It lists:

- each `core/image` block with no alternative text;
- each image of a Føhn block attribute with the `image` or `gallery` control whose attachment has no alternative text in the media library;
- a second level 1 heading;
- a jump in heading levels, for example from H2 to H4.

The headings are read in document order from the `core/heading` blocks and from the attributes of Føhn blocks with the [`headingLevel` control](#controls). Inner blocks are included. Give each heading level that a template prints the `headingLevel` control, so the checks see the heading:

```php
public static function attributes(): array
{
    return [
        'title' => ['type' => 'string'],
        'titleLevel' => ['type' => 'integer', 'control' => 'headingLevel', 'default' => 2],
        'imageId' => ['type' => 'integer', 'control' => 'image', 'label' => 'Background'],
    ];
}
```

An image that has no meaning, for example an ornament, needs no alternative text. Apply the **Decorative** style to the `core/image` block: the checks then ignore it. The style adds the `is-style-decorative` class.

Each issue has a **Select the block** button. The panel shows nothing when the content has no issue. Each time the pre-publish sidebar opens, the checks read the alternative texts of the media library again, so an alternative text added there counts without a reload.

The issues are warnings by default: the post can still be published. To refuse publication while the content has issues, set `blockPublication` in `prepublish-checks.config.php`:

```php
// app/prepublish-checks.config.php
return new PrepublishChecksConfig(blockPublication: true);
```

See [PrepublishChecksConfig](/api/prepublish-checks-config).

The editor then refuses a save that publishes or schedules the post, or that updates a published post, and shows the issues in the "Publishing failed" notice. Drafts, autosaves and previews still save.

The checks read the block attributes in the editor. They do not check the rendered HTML or the color contrast. They load only in the block post editor, not on the block widgets screen or in the Customizer.

To remove the checks in a project, unregister the `foehn-prepublish-checks` plugin with `wp.plugins.unregisterPlugin()`, and remove the `editor.preSavePost` filter of the `foehn/prepublish-checks` namespace with `wp.hooks.removeFilter()`.

Like the registrar, the script is generic. The installer copies it to `wp-content/foehn/prepublish-checks.js`. When the file is missing, Føhn skips the checks and, in debug mode, raises a warning that tells you to run `composer install`.

## Where the registrar comes from

The editor script that reads block schemas and builds sidebar controls is a single generic file, identical for every Foehn project. It is generated into the web root — `wp-content/foehn/editor.js` — when you run `composer install` or `composer update`, the same way Foehn already generates `wp-config.php`, `index.php`, and the mu-plugin loader.

This exists because the framework itself lives in `vendor/studiometa/foehn/`, outside the document root, and cannot be served to a browser directly. Copying it into the web root gives it a real, cacheable URL and genuine line numbers in devtools.

If the file is missing — a fresh clone before its first `composer install`, or a deployment that skipped it — no Foehn block registers client-side. The block inserter loses every Foehn block, and existing ones on a page show as "unsupported". Foehn does not fail silently here: it logs a message to the browser console explaining that the registrar is missing and that it is generated by `composer install`, so the symptom points straight at the fix.

The same `composer install` copies `wp-content/foehn/schedule.js`, the "Schedule" panel of every block. See [Scheduled Blocks](./scheduled-blocks).

## No build step, ever

Adding or editing a block never requires a `composer install`, a JavaScript build, or an npm dependency. The registrar is static and does not change when you add a block; the block definitions it reads — names, titles, attribute schemas, container configuration — come from Foehn's discovery, the same mechanism that already finds your post types and hooks, and refresh on every request in development or whenever the discovery cache is warmed in production.

Write the PHP class, write the Twig template, and the block is authorable. There is nothing to install, nothing to compile, and no `package.json` involved.

## Styling a block

A block's own CSS and JS are named after the block, and are loaded when the files exist:

| File                            | Loaded                                                         |
| ------------------------------- | -------------------------------------------------------------- |
| `assets/css/blocks/callout.css` | front end and editor                                           |
| `assets/js/blocks/callout.js`   | front end, when the block is used, as a `type="module"` script |

Nothing declares them — `theme/callout` finds `callout.css` and `callout.js` because of their names. Both are attached to the block type, so WordPress loads them only on pages that render the block, and loads the stylesheet into the editor too. That last part is what makes the canvas look like the site: it is the same markup with the same stylesheet. A theme stylesheet that holds the block styles, such as a Tailwind build, and the theme script go into the editor through the `enqueue_block_assets` action, which WordPress loads inside the editor iframe.

The script is a script module, so `import` works in it — including `@wordpress/interactivity`, which WordPress resolves through its import map. These files are served as they are, so they are also outside any build pipeline. Keep them plain CSS and plain JS, and a block stays self-contained — it works in a checkout that has never run `npm install`. Anything that needs Tailwind or bundling belongs in the theme's main stylesheet instead.

## See Also

- [Native Blocks](./native-blocks)
- [Scheduled Blocks](./scheduled-blocks)
- [API Reference: #[AsBlock]](/api/as-block)
- [API Reference: BlockInterface](/api/block-interface)
