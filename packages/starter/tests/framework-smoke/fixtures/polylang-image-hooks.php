<?php

declare(strict_types=1);

use Studiometa\Foehn\Images\ContentImageHooks;
use Studiometa\Foehn\Images\GlideConfig;
use Studiometa\Foehn\Images\GlideTransformer;

/**
 * A mu-plugin that `PolylangTest` installs for its file: the images of the content go
 * through Glide, and `home_url()` adds the language as WPML does.
 *
 * WPML adds the language of the page to every `home_url()`. Polylang adds it only to
 * the home page, so it does not show the bug alone. This filter adds it to the URLs of
 * the image route only: the other tests of the file keep the links of Polylang.
 */
add_action('init', static function (): void {
    $hooks = new ContentImageHooks(new GlideTransformer(new GlideConfig()));
    add_filter('wp_content_img_tag', [$hooks, 'rewrite'], 10, 3);
});

add_filter(
    'home_url',
    static function (string $url, string $path): string {
        if (
            !str_starts_with(ltrim($path, '/'), GlideTransformer::ROUTE . '/')
            || !function_exists('pll_current_language')
        ) {
            return $url;
        }

        $language = pll_current_language();

        if (!is_string($language) || $language === pll_default_language()) {
            return $url;
        }

        $home = untrailingslashit((string) get_option('home'));

        return $home . '/' . $language . substr($url, strlen($home));
    },
    10,
    2,
);
