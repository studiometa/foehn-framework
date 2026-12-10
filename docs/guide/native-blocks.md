# Native Blocks

A custom block in WordPress needs a `block.json` file, a React `edit` component and a build step, even when the block only shows a few fields. A Føhn block is a PHP class and a Twig template, with no JavaScript to write:

```php
#[AsBlock(name: 'theme/alert', title: 'Alert')]
final readonly class AlertBlock implements BlockInterface { /* attributes(), compose(), render() */ }
```

Discovery registers the block with `register_block_type()` on `init`. Its attributes come from `attributes()`. WordPress calls `render()` each time the block renders, on the site and in the editor. `render()` calls `compose()` to build the template context, then renders the Twig template. A block with `interactivity: true` can also use the WordPress Interactivity API.

`wp foehn make:block Alert` creates the class (add `--interactive` for an interactive block). See [Scaffolding Commands](/guide/cli-scaffolding). The parameters of the attribute are on the [`#[AsBlock]`](/api/as-block) page.

For how a block's `attributes()` schema becomes sidebar controls, and how the editor draws the block from its own template and makes it editable in place, with no JavaScript to write, see the [Block Editor](./block-editor) guide.

## Basic Native Block

```php
<?php
// app/Blocks/Alert/AlertBlock.php

namespace App\Blocks\Alert;

use Studiometa\Foehn\Attributes\AsBlock;
use Studiometa\Foehn\Contracts\BlockInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use WP_Block;

#[AsBlock(
    name: 'theme/alert',
    title: 'Alert',
    category: 'widgets',
    icon: 'warning',
)]
final readonly class AlertBlock implements BlockInterface
{
    public function __construct(
        private ViewEngineInterface $view,
    ) {}

    public static function attributes(): array
    {
        return [
            'type' => [
                'type' => 'string',
                'default' => 'info',
            ],
            'message' => [
                'type' => 'string',
                'default' => '',
            ],
        ];
    }

    public function compose(array $attributes, string $content, WP_Block $block): array
    {
        return [
            'type' => $attributes['type'],
            'message' => $attributes['message'],
            'content' => $content,
        ];
    }

    public function render(array $attributes, string $content, WP_Block $block): string
    {
        $context = $this->compose($attributes, $content, $block);
        return $this->view->render('blocks/alert', $context);
    }
}
```

## Template

```twig
{# templates/blocks/alert.twig #}
<div class="alert alert--{{ type }}">
    {% if message %}
        <p class="alert__message">{{ message }}</p>
    {% endif %}

    {% if content %}
        <div class="alert__content">{{ content|raw }}</div>
    {% endif %}
</div>
```

## Interactive Blocks

For blocks with client-side interactivity, use the WordPress Interactivity API. Set `interactivity: true` and implement `InteractiveBlockInterface`:

- The framework adds `interactivity: true` to the block supports.
- On each render, it registers the array of `initialState()` with `wp_interactivity_state()`, under `interactivityNamespace` (default: the block name), when the array is not empty.
- It does not call `initialContext()` and does not write `data-wp-context`. Give the context to the template from `compose()`, and print it with `wp_context()`.

```php
<?php
// app/Blocks/Counter/CounterBlock.php

namespace App\Blocks\Counter;

use Studiometa\Foehn\Attributes\AsBlock;
use Studiometa\Foehn\Contracts\InteractiveBlockInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use WP_Block;

#[AsBlock(
    name: 'theme/counter',
    title: 'Counter',
    category: 'widgets',
    icon: 'calculator',
    interactivity: true,
)]
final readonly class CounterBlock implements InteractiveBlockInterface
{
    public function __construct(
        private ViewEngineInterface $view,
    ) {}

    public static function attributes(): array
    {
        return [
            'initialCount' => [
                'type' => 'number',
                'default' => 0,
            ],
            'step' => [
                'type' => 'number',
                'default' => 1,
            ],
        ];
    }

    public static function initialState(): array
    {
        // Global state shared across all counter instances
        return [
            'totalClicks' => 0,
        ];
    }

    public function initialContext(array $attributes): array
    {
        // Per-instance context
        return [
            'count' => $attributes['initialCount'],
            'step' => $attributes['step'],
        ];
    }

    public function compose(array $attributes, string $content, WP_Block $block): array
    {
        return [
            'initialCount' => $attributes['initialCount'],
            'step' => $attributes['step'],
            'context' => $this->initialContext($attributes),
        ];
    }

    public function render(array $attributes, string $content, WP_Block $block): string
    {
        $context = $this->compose($attributes, $content, $block);
        return $this->view->render('blocks/counter', $context);
    }
}
```

## Interactive Template

```twig
{# templates/blocks/counter.twig #}
<div
    class="counter"
    data-wp-interactive="theme/counter"
    {{ wp_context(context) }}
>
    <button
        class="counter__button counter__button--decrement"
        data-wp-on--click="actions.decrement"
    >
        -
    </button>

    <span
        class="counter__value"
        data-wp-text="context.count"
    >
        {{ context.count }}
    </span>

    <button
        class="counter__button counter__button--increment"
        data-wp-on--click="actions.increment"
    >
        +
    </button>
</div>
```

## View Script

```javascript
// assets/js/blocks/counter.js
import { store, getContext } from "@wordpress/interactivity";

store("theme/counter", {
  actions: {
    increment() {
      const context = getContext();
      context.count += context.step;
    },
    decrement() {
      const context = getContext();
      context.count -= context.step;
    },
  },
});
```

## Twig Interactivity Helpers

These Twig functions print the directives of the Interactivity API. Each one escapes its values.

| Function                         | Output                                     |
| -------------------------------- | ------------------------------------------ |
| `wp_interactive(namespace)`      | `data-wp-interactive="namespace"`          |
| `wp_context(context)`            | `data-wp-context='{...}'` (JSON)           |
| `wp_bind(attribute, value)`      | `data-wp-bind--attribute="value"`          |
| `wp_on(event, action)`           | `data-wp-on--event="action"`               |
| `wp_class(class, condition)`     | `data-wp-class--class="condition"`         |
| `wp_text(expression)`            | `data-wp-text="expression"`                |
| `wp_directive(directive, value)` | `data-wp-directive="value"`, any directive |

```twig
<div {{ wp_interactive('theme/counter') }} {{ wp_context({ count: 0 }) }}>
    <button {{ wp_on('click', 'actions.increment') }} {{ wp_bind('disabled', 'state.isLoading') }}>+</button>
    <span {{ wp_text('context.count') }} {{ wp_class('is-zero', '!context.count') }}>0</span>
</div>
```

### wp_context

Outputs the `data-wp-context` attribute with JSON-encoded data:

```twig
<div {{ wp_context({ count: 0, isOpen: false }) }}>
{# Outputs: data-wp-context='{"count":0,"isOpen":false}' #}
```

### wp_directive

Outputs any `data-wp-*` directive:

```twig
<button {{ wp_directive('on--click', 'actions.toggle') }}>
{# Outputs: data-wp-on--click="actions.toggle" #}

<div {{ wp_directive('class--active', 'context.isActive') }}>
{# Outputs: data-wp-class--active="context.isActive" #}
```

## Block Supports

`supports` goes to `register_block_type()`. The framework adds `html: false` when you do not set `html`, because a Føhn block is dynamic and "Edit as HTML" can only break it. With `interactivity: true`, it also adds `interactivity: true`.

```php
#[AsBlock(
    name: 'theme/card',
    title: 'Card',
    supports: [
        'align' => ['wide', 'full'],
        'color' => [
            'background' => true,
            'text' => true,
        ],
        'spacing' => [
            'padding' => true,
            'margin' => true,
        ],
        'typography' => [
            'fontSize' => true,
        ],
    ],
)]
```

## Block Categories

WordPress core registers the categories `text`, `media`, `design`, `widgets`, `theme`, `embed` and `reusable`. A block in one of them needs no extra registration. `wp foehn make:block` uses `theme`.

Register a custom category only for a slug that core does not provide:

```php
<?php

namespace App\Blocks;

use Studiometa\Foehn\Attributes\AsBlockCategory;

#[AsBlockCategory(slug: 'acme', title: 'Acme Blocks', icon: 'star-filled')]
final class AcmeBlocks {}
```

The categories go first in the inserter. A slug that is already registered, by core or by another class, is skipped. See [`#[AsBlockCategory]`](/api/as-block-category#registration).

## Block Hooks

A block can insert itself next to or inside other blocks, with no edit of the content. Give the anchor block names and the positions in `blockHooks`:

```php
#[AsBlock(
    name: 'theme/photo-licence',
    title: 'Photo licence',
    blockHooks: ['theme/contact-sheet' => 'after'],
)]
final readonly class PhotoLicenceBlock implements BlockInterface
{
    // ...
}
```

The positions are `'before'` and `'after'` the anchor block, and `'firstChild'` and `'lastChild'` inside it. WordPress inserts the block in templates, template parts, patterns, navigation menus and post content, with the default values of its attributes. An author can remove a hooked block from one place in the "Plugins" panel of the anchor block. See [`#[AsBlock]`](/api/as-block#block-hooks).

## Block Styles and Variations

A block style is an alternative look of a block. An author picks it in the "Styles" panel of the block, and WordPress adds the class `is-style-<name>`. A block variation is a block with preset attributes or inner blocks, which shows as its own item in the inserter. Both attributes work for core blocks and for theme blocks, and both are repeatable. Put them on any class:

```php
<?php

namespace App\Blocks;

use Studiometa\Foehn\Attributes\AsBlockStyle;
use Studiometa\Foehn\Attributes\AsBlockVariation;

#[AsBlockStyle(
    block: 'core/group',
    name: 'field-note',
    label: 'Field note',
    inlineStyle: '.wp-block-group.is-style-field-note { border-left: 2px solid; padding-left: 1rem; }',
)]
#[AsBlockVariation(
    block: 'core/group',
    name: 'field-note',
    title: 'Field note',
    attributes: ['tagName' => 'aside', 'className' => 'is-style-field-note'],
    innerBlocks: [['core/paragraph']],
    isActive: ['className'],
)]
final class FieldNote {}
```

`BlockStyleDiscovery` calls `register_block_style()` on `init`. `BlockVariationDiscovery` adds the variations through the `get_block_type_variations` filter. Both are registered on the server, so they need no editor JavaScript. See [`#[AsBlockStyle]`](/api/as-block-style) and [`#[AsBlockVariation]`](/api/as-block-variation).

## Full Configuration Example

```php
#[AsBlock(
    name: 'theme/accordion',
    title: 'Accordion',
    category: 'theme',
    icon: 'list-view',
    description: 'Expandable accordion sections',
    keywords: ['faq', 'collapse', 'toggle'],
    supports: [
        'align' => true,
        'html' => false,
    ],
    parent: null,
    ancestor: [],
    interactivity: true,
    interactivityNamespace: 'theme/accordion',
    allowedBlocks: ['core/heading', 'core/paragraph'],
    innerBlocksTemplate: [['core/heading', ['level' => 3]]],
    innerBlocksTemplateLock: 'insert',
)]
```

## File Structure

```
app/Blocks/
├── Alert/
│   └── AlertBlock.php
├── Counter/
│   └── CounterBlock.php
└── Accordion/
    └── AccordionBlock.php

templates/blocks/
├── alert.twig
├── counter.twig
└── accordion.twig

assets/css/blocks/
├── counter.css
└── accordion.css

assets/js/blocks/
├── counter.js
└── accordion.js
```

A block's assets are named after the block and loaded when they exist — nothing declares them. `theme/counter` picks up `assets/css/blocks/counter.css` on the front end and in the editor, and `assets/js/blocks/counter.js` on the front end as a `type="module"` script. Both load only on pages that render the block. A block that needs neither file simply has neither.

## Attribute Parameters

See [`#[AsBlock]`](/api/as-block#parameters) for all the parameters and their defaults.

No editor JavaScript is needed. Foehn derives the sidebar controls from the block's `attributes()` schema and draws the block in the editor from its own server-side rendering, so a block is a PHP class plus a Twig template and nothing else. See the [Block Editor](./block-editor) guide for the control table and how `allowedBlocks` / `innerBlocksTemplate` / `innerBlocksTemplateLock` turn a block into a container.

## See Also

- [Block Editor](./block-editor)
- [ACF Blocks](./acf-blocks)
- [Block Patterns](./block-patterns)
- [API Reference: #[AsBlock]](/api/as-block)
- [API Reference: BlockInterface](/api/block-interface)
- [API Reference: InteractiveBlockInterface](/api/interactive-block-interface)
