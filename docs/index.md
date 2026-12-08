---
layout: home
title: Føhn — Modern WordPress development
titleTemplate: false

hero:
  name: Føhn
  text: Modern WordPress Development
  tagline: Attribute-based auto-discovery for hooks, post types, blocks, and more
  actions:
    - theme: brand
      text: Get Started
      link: /guide/getting-started
    - theme: alt
      text: View on GitHub
      link: https://github.com/studiometa/foehn-framework

features:
  - icon: 🚀
    title: Attributes, no registration
    details: Put an attribute on a class. Discovery finds it and registers it with WordPress on the right hook.
    link: /guide/discovery
    linkText: How discovery works
  - icon: 📝
    title: Post types and queries
    details: Post types, meta and taxonomies on Timber models, with fluent queries.
    link: /guide/post-types
    linkText: Post types
  - icon: 🧱
    title: Blocks
    details: Native blocks with Twig templates, edited in place in the editor, with the Interactivity API.
    link: /guide/native-blocks
    linkText: Native blocks
  - icon: ⚡
    title: Page cache and images
    details: Static pages that nginx serves without PHP, and image transforms from the bucket.
    link: /guide/page-cache
    linkText: Page cache
  - icon: 🔎
    title: Diagnostics
    details: WP-CLI commands that show what the project declares, the last errors and what a request ran.
    link: /guide/cli-diagnostics
    linkText: Diagnostic commands
  - icon: 🐳
    title: Runtime Image
    details: A published WordPress image with the page cache, media proxy and backup rules already installed.
    link: /guide/docker-image
    linkText: The Docker image
---

## Quick Example

A post type, a block and a hook. Each class is in the app directory of the theme. Føhn finds the attributes and registers each class with WordPress: there is no `register_post_type()`, no `register_block_type()` and no `add_action()` to write.

```php
<?php
// app/Models/Event.php

namespace App\Models;

use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Models\Post;

#[AsPostType(name: 'event', singular: 'Event', plural: 'Events', hasArchive: true)]
final class Event extends Post {}
```

```php
<?php
// app/Blocks/UpcomingEventsBlock.php

namespace App\Blocks;

use App\Models\Event;
use Studiometa\Foehn\Attributes\AsBlock;
use Studiometa\Foehn\Contracts\BlockInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use WP_Block;

#[AsBlock(name: 'theme/upcoming-events', title: 'Upcoming events', category: 'widgets')]
final readonly class UpcomingEventsBlock implements BlockInterface
{
    public function __construct(
        private ViewEngineInterface $view,
    ) {}

    public static function attributes(): array
    {
        return ['count' => ['type' => 'integer', 'default' => 3]];
    }

    public function compose(array $attributes, string $content, WP_Block $block): array
    {
        return ['events' => Event::query()->limit($attributes['count'])->get()];
    }

    public function render(array $attributes, string $content, WP_Block $block): string
    {
        return $this->view->render('blocks/upcoming-events', $this->compose($attributes, $content, $block));
    }
}
```

```php
<?php
// app/Hooks/ThemeHooks.php

namespace App\Hooks;

use Studiometa\Foehn\Attributes\AsAction;
use Studiometa\Foehn\Attributes\AsFilter;

final class ThemeHooks
{
    #[AsAction('after_setup_theme')]
    public function setupTheme(): void
    {
        add_theme_support('post-thumbnails');
    }

    #[AsFilter('excerpt_length')]
    public function excerptLength(): int
    {
        return 30;
    }
}
```

The block renders `templates/blocks/upcoming-events.twig`. See [Post Types](/guide/post-types), [Native Blocks](/guide/native-blocks) and [Hooks](/guide/hooks).

## Acknowledgements

Føhn stands on the shoulders of giants. We're grateful to the following projects and their maintainers:

### Core Dependencies

- **[Tempest Framework](https://github.com/tempestphp/tempest-framework)** by Brent Roose — The discovery-first PHP framework that powers Føhn's attribute-based auto-discovery and dependency injection
- **[Timber](https://github.com/timber/timber)** by Upstatement — The incredible library that brings Twig templating to WordPress

### Inspirations

- **[Acorn](https://github.com/roots/acorn)** by Roots — Pioneered Laravel-style development in WordPress and inspired our approach to modern WordPress DX
- **[Symfony](https://symfony.com/)** — The `#[AsEventListener]` and other attributes inspired our hook registration syntax

### Tools

- **[ACF Builder](https://github.com/StoutLogic/acf-builder)** by StoutLogic — Fluent PHP API for defining ACF fields
- **[Pest](https://pestphp.com/)** — Elegant testing framework used for our test suite
- **[Mago](https://github.com/carthage-software/mago)** — PHP toolchain for linting and formatting

<style>
:root {
  --vp-home-hero-name-color: transparent;
  --vp-home-hero-name-background: -webkit-linear-gradient(120deg, #22c55e 30%, #10b981);

  --vp-c-brand-1: #16a34a;
  --vp-c-brand-2: #22c55e;
  --vp-c-brand-3: #4ade80;
}

.dark {
  --vp-c-brand-1: #4ade80;
  --vp-c-brand-2: #22c55e;
  --vp-c-brand-3: #16a34a;
}
</style>
