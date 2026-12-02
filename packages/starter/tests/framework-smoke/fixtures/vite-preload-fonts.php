<?php

declare(strict_types=1);

/**
 * A mu-plugin that the Vite font tests install: it enqueues the stylesheet of the build in
 * `smoke-vite-fonts/` beside it and preloads its fonts, as the AssetHooks of a theme do.
 */
add_action('wp_enqueue_scripts', static function (): void {
    new \Studiometa\Foehn\Assets\ViteManifest(
        WPMU_PLUGIN_DIR . '/smoke-vite-fonts',
        WPMU_PLUGIN_URL . '/smoke-vite-fonts',
    )
        ->enqueue('src/app.css', handle: 'smoke-fonts')
        ->preloadFonts('src/app.css', only: ['body.*']);
});
