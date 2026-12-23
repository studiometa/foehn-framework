---
layout: home
title: Føhn — Modern WordPress development
titleTemplate: false

hero:
  name: Føhn
  text: Modern WordPress development, with attributes.
  tagline: Put an attribute on a class. Føhn finds it and registers your hooks, post types, blocks and commands with WordPress. Then cache, translate, deploy and debug the site with the same tools.
  actions:
    - theme: brand
      text: Get started
      link: /guide/getting-started
    - theme: alt
      text: Watch the tour · 2 min
      link: "#tour"
    - theme: alt
      text: View on GitHub
      link: https://github.com/studiometa/foehn-framework

features:
  - icon:
      {
        svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7V4h3M20 7V4h-3M4 17v3h3M20 17v3h-3M9 12h6M12 9v6"/></svg>',
      }
    title: Attributes, no registration
    details: Put an attribute on a class. Discovery finds it and registers it with WordPress on the right hook.
    link: /guide/discovery
    linkText: How discovery works
  - icon:
      {
        svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v6c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 11v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/></svg>',
      }
    title: Post types and queries
    details: Post types, meta and taxonomies on Timber models, with fluent queries.
    link: /guide/post-types
    linkText: Post types
  - icon:
      {
        svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="13" y="3" width="8" height="8" rx="1.5"/><rect x="3" y="13" width="8" height="8" rx="1.5"/><rect x="13" y="13" width="8" height="8" rx="1.5"/></svg>',
      }
    title: Blocks
    details: Native blocks with Twig templates, edited in place in the editor, with the Interactivity API.
    link: /guide/native-blocks
    linkText: Native blocks
  - icon:
      {
        svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 2L4 14h7l-1 8 9-12h-7l1-8z"/></svg>',
      }
    title: Page cache and images
    details: Static pages that nginx serves without PHP, and image transforms from the bucket.
    link: /guide/page-cache
    linkText: Page cache
  - icon:
      {
        svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5h8M7 3v2M5 5c0 4 3 7 6 8M10 5c-1 4-4 7-7 8"/><path d="M13 21l4-10 4 10M14.5 17.5h5"/></svg>',
      }
    title: Translate the whole site
    details: Posts, terms, menus and theme strings, translated on the server with a local engine. No text leaves the server.
    link: /guide/translate
    linkText: Translate
  - icon:
      {
        svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4M11 8v3M11 14h.01"/></svg>',
      }
    title: Diagnostics
    details: WP-CLI commands that show what the project declares, the last PHP and browser errors and what a request ran.
    link: /guide/cli-diagnostics
    linkText: Diagnostic commands
  - icon:
      {
        svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="7" width="16" height="12" rx="3"/><path d="M12 3v4"/><circle cx="9" cy="13" r="1"/><circle cx="15" cy="13" r="1"/></svg>',
      }
    title: Ready for AI agents
    details: Agent skills ship with each package. Abilities let an agent find and run the tasks of a site through MCP.
    link: /guide/ai-agents
    linkText: AI agents
  - icon:
      {
        svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 17l6-6-6-6M12 19h8"/></svg>',
      }
    title: Scaffold, migrate, seed
    details: Make classes, run migrations and fill the database with seeders from WP-CLI.
    link: /guide/cli-scaffolding
    linkText: CLI commands
  - icon:
      {
        svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 8l-9-5-9 5v8l9 5 9-5V8z"/><path d="M3 8l9 5 9-5M12 13v8"/></svg>',
      }
    title: Runtime image and deploy
    details: A published WordPress image with the page cache, media proxy and backup rules, and one command to deploy.
    link: /guide/docker-image
    linkText: The Docker image
---

## Quick Example

A post type, a block and a hook. Each class is in the app directory of the theme. Føhn finds the attributes and registers each class with WordPress: there is no `register_post_type()`, no `register_block_type()` and no `add_action()` to write.

::: code-group

```php [Event.php]
<?php
// app/Models/Event.php

namespace App\Models;

use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Models\Post;

#[AsPostType(name: 'event', singular: 'Event', plural: 'Events', hasArchive: true)]
final class Event extends Post {}
```

```php [UpcomingEventsBlock.php]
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

```php [ThemeHooks.php]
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

:::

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
