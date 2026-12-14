<?php

/**
 * Theme setup: the hooks of themes/php-baseline/functions.php (the starter's
 * hooks, without Føhn), in Sage's app/setup.php. The data of the views comes
 * from the view composers in app/View/Composers.
 */

namespace App;

/** The starter theme, whose Vite build, icons and translations this theme uses. */
const STARTER = 'starter-theme';

// Starter: App\Hooks\ThemeHooks.
add_action('after_setup_theme', static function (): void {
    load_theme_textdomain('starter-theme', get_theme_root() . '/' . STARTER . '/languages');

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
$removeVersion = static fn(string $src): string => str_contains($src, 'ver=')
    ? (string) preg_replace('/([?&])ver=[^&]*&/', '$1', (string) preg_replace('/([?&])ver=[^&]*$/', '', $src))
    : $src;
add_filter('script_loader_src', $removeVersion);
add_filter('style_loader_src', $removeVersion);
add_filter('xmlrpc_enabled', '__return_false');
add_filter('wp_headers', static function (array $headers): array {
    unset($headers['X-Pingback']);

    return $headers;
});

// Starter: App\Hooks\AssetHooks (Føhn: ViteManifest). The starter's own build.
add_action('wp_enqueue_scripts', static function (): void {
    $dist = get_theme_root() . '/' . STARTER . '/dist';
    $uri = get_theme_root_uri() . '/' . STARTER . '/dist/';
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
add_action('init', static function (): void {
    if (!function_exists('wp_register_icon')) {
        return;
    }

    wp_register_icon_collection('sage', ['label' => 'Sage']);

    foreach (glob(get_theme_root() . '/' . STARTER . '/assets/icons/*.svg') ?: [] as $path) {
        $name = basename($path, '.svg');
        wp_register_icon('sage/' . $name, [
            'label' => ucfirst(str_replace(['-', '_'], ' ', $name)),
            'file_path' => $path,
        ]);
    }
});

// Starter: App\JsonLd\PostJsonLd (Føhn: JsonLdDiscovery, JsonLd::script()). The
// array by hand, in the order of spatie/schema-org's output.
add_action(
    'wp_head',
    static function (): void {
        if (!is_singular('post')) {
            return;
        }

        $post = get_queried_object();

        if (!$post instanceof \WP_Post) {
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
