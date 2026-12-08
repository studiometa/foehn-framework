# InteractiveBlockInterface

Interface for interactive Gutenberg blocks using the WordPress Interactivity API.

## Signature

```php
<?php

namespace Studiometa\Foehn\Contracts;

interface InteractiveBlockInterface extends BlockInterface
{
    /**
     * Define initial state for the Interactivity API store.
     * This state is shared across all instances of this block type.
     *
     * @return array<string, mixed> Global state data
     */
    public static function initialState(): array;

    /**
     * Define initial context for this block instance.
     * This context is specific to each block instance.
     *
     * @param array<string, mixed> $attributes Block attributes
     * @return array<string, mixed> Per-instance context data
     */
    public function initialContext(array $attributes): array;
}
```

## Methods

### initialState()

Define global state shared across all block instances. The framework registers it with `wp_interactivity_state()` when the block renders, on each render, under the `interactivityNamespace` of `#[AsBlock]` (default: the block name). It registers it only when `#[AsBlock]` has `interactivity: true` and the array is not empty.

```php
public static function initialState(): array
{
    return [
        'totalClicks' => 0,
        'isLoading' => false,
    ];
}
```

### initialContext()

Define per-instance context. The framework does not call this method and does not write `data-wp-context`. Give the context to the template from `compose()`, and print it with the Twig function `wp_context()`, as in the [template](#template) below.

```php
public function initialContext(array $attributes): array
{
    return [
        'count' => $attributes['initialCount'],
        'step' => $attributes['step'] ?? 1,
    ];
}
```

## Usage

```php
<?php

namespace App\Blocks\Counter;

use Studiometa\Foehn\Attributes\AsBlock;
use Studiometa\Foehn\Contracts\InteractiveBlockInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use WP_Block;

#[AsBlock(
    name: 'theme/counter',
    title: 'Counter',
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
            'initialCount' => ['type' => 'number', 'default' => 0],
            'step' => ['type' => 'number', 'default' => 1],
        ];
    }

    public static function initialState(): array
    {
        return [
            'totalClicks' => 0,
        ];
    }

    public function initialContext(array $attributes): array
    {
        return [
            'count' => $attributes['initialCount'],
            'step' => $attributes['step'],
        ];
    }

    public function compose(array $attributes, string $content, WP_Block $block): array
    {
        return [
            'context' => $this->initialContext($attributes),
        ];
    }

    public function render(array $attributes, string $content, WP_Block $block): string
    {
        return $this->view->render('blocks/counter', $this->compose($attributes, $content, $block));
    }
}
```

## Template

```twig
{# templates/blocks/counter.twig #}
<div
    class="counter"
    data-wp-interactive="theme/counter"
    {{ wp_context(context) }}
>
    <button data-wp-on--click="actions.decrement">-</button>
    <span data-wp-text="context.count">{{ context.count }}</span>
    <button data-wp-on--click="actions.increment">+</button>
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

## Related

- [Guide: Native Blocks](/guide/native-blocks)
- [`#[AsBlock]`](./as-block)
- [`BlockInterface`](./block-interface)
