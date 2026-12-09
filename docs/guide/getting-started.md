# Getting Started

Føhn is a modern WordPress framework powered by [Tempest Framework](https://github.com/tempestphp/tempest-framework). It brings attribute-based auto-discovery to WordPress development, eliminating boilerplate code for hooks, post types, blocks, and more.

## Why Føhn?

Traditional WordPress development requires manually registering every hook, post type, and block. It also lacks modern OOP practices like dependency injection and autowiring. Føhn changes this with PHP 8 attributes and a powerful DI container:

**Before (Traditional WordPress):**

```php
// functions.php - scattered registrations
add_action('init', function () {
    register_post_type('product', [
        'public' => true,
        'label' => 'Products',
        'has_archive' => true,
        // ... 20 more lines
    ]);
});

add_action('after_setup_theme', function () {
    add_theme_support('post-thumbnails');
});

add_filter('excerpt_length', fn () => 30);
```

**After (Føhn):**

```php
// app/Models/Product.php
#[AsPostType(name: 'product', singular: 'Product', plural: 'Products', hasArchive: true)]
final class Product extends Post {}

// app/Hooks/ThemeHooks.php
final class ThemeHooks
{
    // Dependencies are autowired
    public function __construct(
        private readonly MyService $service,
    ) {}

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

## Features

- **Hooks**: `#[AsAction]` and `#[AsFilter]` for WordPress hooks. See [Hooks](/guide/hooks).
- **Post types and taxonomies**: `#[AsPostType]`, `#[AsPostMeta]` and `#[AsTaxonomy]`, with Timber models and fluent queries. See [Post Types](/guide/post-types), [Taxonomies](/guide/taxonomies) and [Querying Posts](/guide/querying-posts).
- **Views**: `#[AsContextProvider]`, `#[AsTemplateController]` and section rendering. See [Context Providers](/guide/context-providers) and [Template Controllers](/guide/template-controllers).
- **Blocks**: `#[AsBlock]` with the Interactivity API, block patterns, block bindings and scheduled blocks. See [Native Blocks](/guide/native-blocks).
- **ACF**: `#[AsAcfBlock]`, `#[AsAcfFieldGroup]` and `#[AsAcfOptionsPage]`, from the separate `studiometa/foehn-acf` package. See [ACF Blocks](/guide/acf-blocks).
- **Images**: `image_url()` with on-demand transforms through Glide, and an nginx cache. See [Images](/guide/images).
- **REST API and routing**: `#[AsRestRoute]` and `#[AsRewriteRule]`. See [REST API](/guide/rest-api).
- **Crons and jobs**: `#[AsCron]` for recurring tasks and `#[AsJob]` for background work, on Action Scheduler. See [Cron](/guide/cron) and [Jobs](/guide/jobs).
- **Caching**: a PSR-16 `CacheInterface` with tags, and a static page cache that nginx or Apache serves. See [Caching](/guide/caching) and [Page Cache](/guide/page-cache).
- **Search and places**: native search with Loupe (`studiometa/foehn-search`), and a place locator with a map (`studiometa/foehn-places`). See [Search](/guide/search) and [Place Locator](/guide/places).
- **Seeders and migrations**: `#[AsSeeder]` for sample content, `MigratesUp` for changes to the data of a site. See [Seeders](/guide/seeders) and [Migrations](/guide/migrations).
- **Error reporting**: reporters for Sentry and OpenTelemetry, and the failures of jobs and crons. See [Error Reporting](/guide/error-reporting).
- **Debugging**: `wp foehn inspect`, `errors`, `log` and `trace` show what the project declares and what a request ran. See [Diagnostic Commands](/guide/cli-diagnostics).
- **Upgrades**: `wp foehn upgrade` prints the changes of an update, and a Rector config applies the mechanical part. See [Upgrading](/guide/upgrading).

## Requirements

- PHP 8.5+
- WordPress 7.0+
- Composer
- WP-CLI 3, from Composer (`wp-cli/wp-cli-bundle`)

## Next steps

- **New project?** Start with the [Starter Theme](/guide/starter-theme): a working WordPress theme in minutes, with nothing in it you have to delete.
- **Want to see everything first?** Read the [Demo Project](/guide/demo): one worked example of each attribute, and the theme the end-to-end tests run against.
- **Existing theme?** Follow the [Manual Installation](/guide/installation) guide.
- Then read [Configuration](/guide/configuration), [Directory Structure](/guide/theme-conventions) and [Discovery](/guide/discovery).
