<?php

/**
 * PHP baseline: the starter's pages, in plain PHP templates, without Timber and
 * without Føhn.
 *
 * The `php-baseline` scenario of the benchmark activates this theme. It renders the
 * same HTML as the starter and as themes/timber-baseline, so that the three
 * scenarios measure the cost of each layer: plain WordPress, then Timber, then
 * Føhn. Only core WordPress functions: no Composer package, no template engine.
 *
 * The hooks are those of timber-baseline/functions.php, without Timber. The
 * Timber-specific output (the excerpt's "Read More" link, the pagination with its
 * empty "…" link) is copied here, so that the HTML stays the same.
 */

declare(strict_types=1);

/** The starter theme, whose Vite build, icons and translations this theme uses. */
const BASELINE_STARTER = 'starter-theme';

// Starter: App\Hooks\ThemeHooks.
add_action('after_setup_theme', static function (): void {
    load_theme_textdomain('starter-theme', get_theme_root() . '/' . BASELINE_STARTER . '/languages');

    add_theme_support('post-thumbnails');
    add_theme_support('title-tag');
    add_theme_support('html5', [
        'search-form',
        'comment-form',
        'comment-list',
        'gallery',
        'caption',
        'style',
        'script',
    ]);
    add_theme_support('responsive-embeds');
    add_theme_support('wp-block-styles');
    add_theme_support('editor-styles');
});
add_filter('excerpt_length', static fn(): int => 30);
add_filter('excerpt_more', static fn(): string => '…');

// Starter: App\Menus\* (Føhn: MenuDiscovery).
add_action('init', static function (): void {
    register_nav_menus(['header' => 'Primary menu', 'footer' => 'Footer menu', 'legal' => 'Legal menu']);
});

// Starter: foehn.config.php hooks (Føhn: CleanHeadTags, DisableEmoji,
// DisableGlobalStyles, DisableOembed, DisableVersionDisclosure, DisableXmlRpc).
add_action('init', static function (): void {
    remove_action('wp_head', 'wlwmanifest_link');
    remove_action('wp_head', 'rsd_link');
    remove_action('wp_head', 'wp_shortlink_wp_head');
    remove_action('wp_head', 'rest_output_link_wp_head');
    remove_action('wp_head', 'print_emoji_detection_script', 7);
    remove_action('wp_print_styles', 'print_emoji_styles');
    remove_action('wp_enqueue_scripts', 'wp_enqueue_global_styles');
    remove_action('wp_footer', 'wp_enqueue_global_styles', 1);
    remove_action('wp_body_open', 'wp_global_styles_render_svg_filters');
    remove_action('wp_enqueue_scripts', 'wp_enqueue_global_styles_custom_css');
    remove_action('wp_head', 'wp_oembed_add_discovery_links');
    remove_action('wp_head', 'wp_generator');
});
$baselineRemoveVersion = static fn(string $src): string => str_contains($src, 'ver=')
    ? (string) preg_replace('/([?&])ver=[^&]*&/', '$1', (string) preg_replace('/([?&])ver=[^&]*$/', '', $src))
    : $src;
add_filter('script_loader_src', $baselineRemoveVersion);
add_filter('style_loader_src', $baselineRemoveVersion);
add_filter('xmlrpc_enabled', '__return_false');
add_filter('wp_headers', static function (array $headers): array {
    unset($headers['X-Pingback']);

    return $headers;
});

// Starter: App\Hooks\AssetHooks (Føhn: ViteManifest). The starter's own build.
add_action('wp_enqueue_scripts', static function (): void {
    $dist = get_theme_root() . '/' . BASELINE_STARTER . '/dist';
    $uri = get_theme_root_uri() . '/' . BASELINE_STARTER . '/dist/';
    $manifest = is_file($dist . '/.vite/manifest.json')
        ? json_decode((string) file_get_contents($dist . '/.vite/manifest.json'), true)
        : null;

    if (!is_array($manifest)) {
        return;
    }

    $entries = [
        ['theme/assets/css/app.css', 'starter-styles', false],
        ['theme/assets/js/app.js',   'starter-app',    true],
    ];

    foreach ($entries as [$entry, $handle, $inFooter]) {
        $chunk = $manifest[$entry] ?? null;

        if (!is_array($chunk)) {
            continue;
        }

        $file = $chunk['file'] ?? null;
        $styles = array_values(array_unique([
            ...(is_string($file) && str_ends_with($file, '.css') ? [$file] : []),
            ...($chunk['css'] ?? []),
        ]));

        foreach ($styles as $index => $href) {
            wp_enqueue_style($index === 0 ? "{$handle}-style" : "{$handle}-style-{$index}", $uri . $href, [], null);
        }

        if (is_string($file) && !str_ends_with($file, '.css')) {
            wp_enqueue_script($handle, $uri . $file, [], null, $inFooter);
        }
    }
});
add_filter(
    'script_loader_tag',
    static fn(string $tag, string $handle, string $src): string => $handle === 'starter-app'
        ? sprintf('<script type="module" src="%s" id="%s"></script>' . "\n", esc_url($src), esc_attr($handle))
        : $tag,
    10,
    3,
);

// Føhn: ThemeIcons and the `icon()` Twig function. The starter's icons, with the
// WordPress Icons API.
// WordPress Icons API.
add_action('init', static function (): void {
    if (!function_exists('wp_register_icon')) {
        return;
    }

    wp_register_icon_collection('php-baseline', ['label' => 'PHP baseline']);

    foreach (glob(get_theme_root() . '/' . BASELINE_STARTER . '/assets/icons/*.svg') ?: [] as $path) {
        $name = basename($path, '.svg');
        wp_register_icon('php-baseline/' . $name, [
            'label' => ucfirst(str_replace(['-', '_'], ' ', $name)),
            'file_path' => $path,
        ]);
    }
});

/** Føhn: the `icon()` Twig function. */
function baseline_icon(string $name, array $args = []): string
{
    return function_exists('wp_get_icon') ? wp_get_icon('php-baseline/' . $name, $args) : '';
}

/**
 * The items of the menu at a location, with the classes and the link that Timber
 * gives (Timber\MenuItem). An empty list when no menu is assigned.
 *
 * @return list<array{title: string, link: string, classes: string, external: bool}>
 */
function baseline_menu_items(string $location): array
{
    static $menus = [];

    if (isset($menus[$location])) {
        return $menus[$location];
    }

    $locations = get_nav_menu_locations();
    $items = isset($locations[$location]) ? wp_get_nav_menu_items($locations[$location]) : false;

    if (!is_array($items)) {
        return $menus[$location] = [];
    }

    _wp_menu_item_classes_by_context($items);
    $home = wp_parse_url(home_url(), PHP_URL_HOST);
    $result = [];

    foreach ($items as $item) {
        if ((int) $item->menu_item_parent !== 0) {
            continue;
        }

        $host = wp_parse_url($item->url, PHP_URL_HOST);
        $classes = array_filter((array) $item->classes);
        $classes[] = 'menu-item-' . $item->ID;
        $result[] = [
            'title' => $item->title,
            'link' => $item->url,
            'classes' => implode(' ', array_unique($classes)),
            'external' => is_string($host) && $host !== $home,
        ];
    }

    return $menus[$location] = $result;
}

/**
 * The pagination of the main query, as Timber\Pagination builds it with
 * `mid_size: 2, end_size: 1`. Null with one page.
 *
 * @return array{prev: ?string, next: ?string, pages: list<array{title: string, link: string, current: bool}>}|null
 */
function baseline_pagination(): ?array
{
    global $wp_query;

    $total = (int) $wp_query->max_num_pages;

    if ($total < 2) {
        return null;
    }

    $current = max(1, (int) get_query_var('paged'));
    $pages = [];
    $dots = false;

    for ($n = 1; $n <= $total; $n++) {
        if ($n === $current) {
            $pages[] = ['title' => (string) $n, 'link' => '', 'current' => true];
            $dots = true;
        } elseif ($n <= 1 || $n >= ($current - 2) && $n <= ($current + 2) || $n > ($total - 1)) {
            $pages[] = ['title' => (string) $n, 'link' => get_pagenum_link($n), 'current' => false];
            $dots = true;
        } elseif ($dots) {
            // Timber prints the dots as a link with an empty href.
            $pages[] = ['title' => '&hellip;', 'link' => '', 'current' => false];
            $dots = false;
        }
    }

    return [
        'prev' => $current > 1 ? get_pagenum_link($current - 1) : null,
        'next' => $current < $total ? get_pagenum_link($current + 1) : null,
        'pages' => $pages,
    ];
}

// Starter: App\JsonLd\PostJsonLd (Føhn: JsonLdDiscovery, JsonLd::script()). The
// array by hand, in the order of spatie/schema-org's output.
add_action(
    'wp_head',
    static function (): void {
        if (!is_singular('post')) {
            return;
        }

        $post = get_queried_object();

        if (!$post instanceof WP_Post) {
            return;
        }

        $url = get_permalink($post);
        $published = get_post_datetime($post, 'date', 'gmt');
        $modified = get_post_datetime($post, 'modified', 'gmt');

        $node = [
            '@type' => 'BlogPosting',
            'url' => $url,
            'mainEntityOfPage' => $url,
            'headline' => get_the_title($post),
            'author' => ['@type' => 'Person', 'name' => get_the_author_meta('display_name', (int) $post->post_author)],
        ];

        if ($published !== false) {
            $node['datePublished'] = $published->format('c');
        }

        if ($modified !== false) {
            $node['dateModified'] = $modified->format('c');
        }

        $node['@id'] = $url . '#article';

        $json = wp_json_encode(
            ['@context' => 'https://schema.org', '@graph' => [$node]],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG,
        );

        if ($json !== false) {
            printf("<script type=\"application/ld+json\" class=\"foehn-json-ld\">%s</script>\n", $json);
        }
    },
    99,
);
