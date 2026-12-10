# Hooks

A theme changes what WordPress does through actions and filters. In a classic theme, `functions.php` grows into a long list of `add_action()` and `add_filter()` calls with closures. With Føhn, you put `#[AsAction]` or `#[AsFilter]` on a public method of a class, and discovery registers the hook with WordPress:

```php
#[AsFilter('excerpt_length')]
public function excerptLength(): int
{
    return 30;
}
```

This method is the callback of the `excerpt_length` filter. The class gets its dependencies from the container, and you can test it as a plain class.

Create a hooks class with `wp foehn make:hooks <name>`. See [Scaffolding Commands](/guide/cli-scaffolding).

## Actions

Use `#[AsAction]` to register action hooks:

```php
<?php

namespace App\Hooks;

use Studiometa\Foehn\Attributes\AsAction;

final class ThemeHooks
{
    #[AsAction('after_setup_theme')]
    public function setupTheme(): void
    {
        add_theme_support('post-thumbnails');
        add_theme_support('title-tag');
        add_theme_support('html5', ['search-form', 'gallery', 'caption']);
    }

    #[AsAction('wp_enqueue_scripts')]
    public function enqueueAssets(): void
    {
        // See the Assets guide for a better approach using WebpackManifest
        wp_enqueue_style('theme-style', get_stylesheet_uri());
        wp_enqueue_script('theme-script', get_template_directory_uri() . '/dist/main.js');
    }
}
```

### Priority and Arguments

You can specify priority and the number of accepted arguments:

```php
#[AsAction('save_post', priority: 20, acceptedArgs: 3)]
public function onSavePost(int $postId, WP_Post $post, bool $update): void
{
    if ($post->post_type !== 'product') {
        return;
    }

    // Handle product save
}
```

### Multiple Actions

A method can respond to multiple actions:

```php
#[AsAction('admin_init')]
#[AsAction('init')]
public function initialize(): void
{
    // Runs on both hooks
}
```

## Filters

Use `#[AsFilter]` to register filter hooks:

```php
<?php

namespace App\Hooks;

use Studiometa\Foehn\Attributes\AsFilter;

final class ContentFilters
{
    #[AsFilter('the_content')]
    public function filterContent(string $content): string
    {
        // Add wrapper div around content
        return '<div class="content-wrapper">' . $content . '</div>';
    }

    #[AsFilter('excerpt_length')]
    public function excerptLength(): int
    {
        return 30;
    }

    #[AsFilter('excerpt_more')]
    public function excerptMore(): string
    {
        return '...';
    }
}
```

### Filter with Multiple Arguments

```php
#[AsFilter('wp_nav_menu_items', priority: 10, acceptedArgs: 2)]
public function addSearchToMenu(string $items, object $args): string
{
    if ($args->theme_location === 'primary') {
        $items .= '<li>' . get_search_form(false) . '</li>';
    }

    return $items;
}
```

## Dependency Injection

Hook handlers support constructor dependency injection:

```php
<?php

namespace App\Hooks;

use App\Services\AnalyticsService;
use Studiometa\Foehn\Attributes\AsAction;

final class AnalyticsHooks
{
    public function __construct(
        private readonly AnalyticsService $analytics,
    ) {}

    #[AsAction('wp_footer')]
    public function trackPageView(): void
    {
        $this->analytics->trackPageView(get_the_ID());
    }
}
```

## How discovery registers hooks

`HookDiscovery` runs in the Early phase, on `after_setup_theme` at priority `1`. These rules follow:

- **A hook that fires before `after_setup_theme` never runs.** WordPress has already fired `plugins_loaded`, `setup_theme` and `muplugins_loaded` when the theme registers its hooks. An `#[AsAction('after_setup_theme')]` with a priority above `1` runs.
- **Only the public methods that the class declares are registered.** A private or protected method, or a method that the class inherits from a parent class, is ignored.
- **The container builds the class on each request.** Discovery gets an instance from the container for each hook it registers, so two hooks of one class can get two instances. Do not share state between the methods through properties.
- **The classes of a package are not discovered.** A hooks class in `vendor/` or in the `Studiometa\Foehn\` namespace is registered only when you name it in `hooks` of `FoehnConfig`. See [Built-in Hooks](#built-in-hooks). An update of a package then cannot change what your site does.

## Organizing Hooks

Group related hooks in dedicated classes:

```
app/Hooks/
├── ThemeHooks.php      # Theme setup, supports
├── AssetHooks.php      # Scripts, styles
├── ContentHooks.php    # Content filters
├── AdminHooks.php      # Admin-only hooks
└── SeoHooks.php        # SEO-related hooks
```

## Common Hooks Reference

### Theme Setup

```php
#[AsAction('after_setup_theme')]
public function setup(): void
{
    // Theme supports
    add_theme_support('post-thumbnails');
    add_theme_support('title-tag');
    add_theme_support('custom-logo');
    add_theme_support('editor-styles');

    // Register menus
    register_nav_menus([
        'primary' => 'Primary Menu',
        'footer' => 'Footer Menu',
    ]);

    // Add image sizes
    add_image_size('hero', 1920, 800, true);
}
```

### Admin Customizations

```php
#[AsAction('admin_menu')]
public function customizeAdminMenu(): void
{
    remove_menu_page('edit-comments.php');
}

#[AsAction('admin_bar_menu', priority: 999)]
public function customizeAdminBar(\WP_Admin_Bar $adminBar): void
{
    $adminBar->remove_node('comments');
}
```

### Login Customizations

```php
#[AsFilter('login_headerurl')]
public function loginLogoUrl(): string
{
    return home_url();
}

#[AsAction('login_enqueue_scripts')]
public function loginStyles(): void
{
    wp_enqueue_style('login-style', get_template_directory_uri() . '/dist/login.css');
}
```

## Built-in Hooks

Føhn provides a collection of **opt-in** reusable hook classes for common WordPress patterns. These are not enabled by default — you choose which ones to activate via the `hooks` configuration option.

### Enabling Built-in Hooks

Create a `foehn.config.php` file in your app directory:

```php
<?php
// app/foehn.config.php

use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Hooks\Cleanup\DisableEmoji;
use Studiometa\Foehn\Hooks\Cleanup\CleanHeadTags;
use Studiometa\Foehn\Hooks\Security\SecurityHeaders;
use Studiometa\Foehn\Hooks\YouTubeNoCookieHooks;

return new FoehnConfig(
    hooks: [
        // Cleanup
        DisableEmoji::class,
        CleanHeadTags::class,

        // Security
        SecurityHeaders::class,

        // GDPR
        YouTubeNoCookieHooks::class,
    ],
);
```

### Hook options {#hook-options}

Some built-in hooks have options. To set them, put an instance of the class in `hooks` instead of the class name. The class name gives the default options, which are the same as the instance without arguments.

```php
<?php
// app/foehn.config.php

use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Hooks\Cleanup\CleanHeadTags;
use Studiometa\Foehn\Hooks\Cleanup\CleanImageSizes;
use Studiometa\Foehn\Hooks\Security\GenericLoginErrors;

return new FoehnConfig(
    hooks: [
        new CleanHeadTags(tags: CleanHeadTags::EXTENDED),
        new CleanImageSizes(keep: ['medium', 'large']),
        new GenericLoginErrors(message: 'The login failed.'),
    ],
);
```

| Hook                   | Option        | Default                                | Description                                                                                                                                   |
| ---------------------- | ------------- | -------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------- |
| `CleanHeadTags`        | `tags`        | `CleanHeadTags::DEFAULT`               | The `wp_head` tags to remove, by the name of the core function that prints them. `CleanHeadTags::PRIORITIES` lists the names that you can use |
| `CleanImageSizes`      | `keep`        | `[]`                                   | The core sizes that WordPress continues to write: `medium`, `medium_large`, `large`, `1536x1536` or `2048x2048`                               |
| `DisableBlockStyles`   | `handles`     | `DisableBlockStyles::DEFAULT_HANDLES`  | The style handles to dequeue                                                                                                                  |
| `GenericLoginErrors`   | `message`     | `null`: the translated default message | The message for each failed login                                                                                                             |
| `YouTubeNoCookieHooks` | `onlyIframes` | `false`: each URL in the text changes  | Change the URLs in `<iframe>` tags only. A link or plain text that contains `youtube.com/embed` does not change                               |

`CleanHeadTags::DEFAULT` removes the wlwmanifest, RSD, shortlink and REST discovery links. `CleanHeadTags::EXTENDED` also removes the generator tag (`wp_generator`), the feed links (`feed_links`, `feed_links_extra`), the emoji script (`print_emoji_detection_script`), the oEmbed discovery links (`wp_oembed_add_discovery_links`) and the resource hints (`wp_resource_hints`). Older projects remove these tags. `EXTENDED` removes only the tags: `DisableEmoji`, `DisableFeeds` and `DisableOembed` also remove the features.

An option of the wrong PHP type, such as `message: 123`, throws a `TypeError`, as for any typed argument. An option with a wrong value, such as an empty message, an unknown tag or a list that holds something other than strings, throws an `InvalidArgumentException`. Both happen when the config file is read. Give each class one time only: `hooks` refuses an instance when its class is also in another entry.

The discovery cache keeps the class names, not the instances. Føhn gives the instance of the config to the container on each request, so the options work with the production cache. When you change the options of a class that is already in `hooks`, you do not have to clear the discovery cache. When you add a class to `hooks`, run `wp foehn discovery:clear` or `wp foehn discovery:generate`, as for a class name.

### Cleanup Hooks

Located in `Studiometa\Foehn\Hooks\Cleanup`:

| Class                       | Description                                                                             |
| --------------------------- | --------------------------------------------------------------------------------------- |
| `CleanContent`              | Remove empty `<p>` tags and archive title prefixes                                      |
| `CleanHeadTags`             | Remove wlwmanifest, RSD, shortlink, REST discovery links. Option: `tags`                |
| `CleanImageSizes`           | Keep `thumbnail` as the only core image size WordPress writes on upload. Option: `keep` |
| `DisableBlockStyles`        | Dequeue Gutenberg block styles (for themes not using blocks). Option: `handles`         |
| `DisableEmoji`              | Remove emoji scripts, styles, and TinyMCE plugin                                        |
| `DisableFeeds`              | Disable RSS/Atom feeds                                                                  |
| `DisableGlobalStyles`       | Remove global styles and SVG filters from wp_head                                       |
| `DisableOembed`             | Disable oEmbed discovery and related scripts                                            |
| `DisableStyleStatesEditing` | Turn off the WordPress 7.1 responsive and state style editing in the block editor       |

### Security Hooks

Located in `Studiometa\Foehn\Hooks\Security`:

| Class                      | Description                                                                                                             |
| -------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| `DisableAuthorSitemap`     | Remove the author sitemaps (core and Rank Math), which list user slugs                                                  |
| `DisableFileEditor`        | Disable theme/plugin editor in admin                                                                                    |
| `DisableVersionDisclosure` | Remove WordPress version from head, feeds, and scripts                                                                  |
| `DisableXmlRpc`            | Disable XML-RPC completely                                                                                              |
| `GenericLoginErrors`       | Show one generic message for every failed login, so a login form does not tell which usernames exist. Option: `message` |
| `RestApiAuth`              | Remove the `/wp/v2/users` REST endpoints for anonymous requests; other endpoints stay public                            |
| `SecurityHeaders`          | Send security headers (X-Content-Type-Options, X-Frame-Options, etc.)                                                   |

`SecurityHeaders` sends its headers from PHP, so a file that the webserver serves alone does not get them. The runtime image sends `X-Content-Type-Options: nosniff` on every response at the nginx `server` level and hides the PHP copy; see [Security headers at the server level](./uploads#security-headers-at-the-server-level).

### Query Hooks

Located in `Studiometa\Foehn\Hooks`:

| Class              | Description                                                     |
| ------------------ | --------------------------------------------------------------- |
| `QueryFiltersHook` | Enable URL-based filtering for custom taxonomies and query vars |

See the [Query Filters Guide](/guide/query-filters) for complete documentation.

### GDPR Hooks

Located in `Studiometa\Foehn\Hooks`:

| Class                  | Description                                                             |
| ---------------------- | ----------------------------------------------------------------------- |
| `YouTubeNoCookieHooks` | Replace YouTube embeds with youtube-nocookie.com. Option: `onlyIframes` |

### Integration Hooks

| Class                                       | Description                                                                                                                                                                                                        |
| ------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `Studiometa\Foehn\Hooks\S3UploadsEndpoint`  | Point `humanmade/s3-uploads` at an S3-compatible endpoint that is not AWS. Reads `S3_UPLOADS_ENDPOINT`, `S3_UPLOADS_PATH_STYLE` and `S3_UPLOADS_CHECKSUMS`. See [Uploads](/guide/uploads#anything-that-is-not-aws) |
| `Studiometa\Foehn\Hooks\StudiometaUi`       | Register the `@ui` and `@svg` Twig namespaces of `studiometa/ui`. Does nothing when the package is not installed. See [Assets](/guide/assets#twig-components)                                                      |
| `Studiometa\Foehn\Images\ContentImageHooks` | Build the `srcset` of images in post content with the configured image transformer. Does nothing without a transformer. See [Images](/guide/images)                                                                |
| `Studiometa\Foehn\Images\ImageCacheHooks`   | Forget the transforms of an image when the image changes or is deleted. Use it with an image transformer. See [Images](/guide/images)                                                                              |

### Example: Production Configuration

```php
<?php
// app/foehn.config.php

use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Hooks\Cleanup\{
    CleanContent,
    CleanHeadTags,
    CleanImageSizes,
    DisableEmoji,
    DisableGlobalStyles,
};
use Studiometa\Foehn\Hooks\Security\{
    DisableFileEditor,
    DisableVersionDisclosure,
    DisableXmlRpc,
    SecurityHeaders,
};
use Studiometa\Foehn\Hooks\YouTubeNoCookieHooks;

return new FoehnConfig(
    hooks: [
        // Cleanup for leaner output
        CleanContent::class,
        CleanHeadTags::class,
        CleanImageSizes::class,
        DisableEmoji::class,
        DisableGlobalStyles::class,

        // Security hardening
        DisableFileEditor::class,
        DisableVersionDisclosure::class,
        DisableXmlRpc::class,
        SecurityHeaders::class,

        // GDPR compliance
        YouTubeNoCookieHooks::class,
    ],
);
```

## See Also

- [Assets Guide](/guide/assets) - Enqueue assets with WebpackManifest
- [API Reference: #[AsAction]](/api/as-action)
- [API Reference: #[AsFilter]](/api/as-filter)
- [API Reference: Kernel](/api/kernel)
