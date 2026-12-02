<?php

declare(strict_types=1);

namespace Demo\Hooks;

use Studiometa\Foehn\Assets\ViteManifest;
use Studiometa\Foehn\Attributes\AsAction;

/**
 * Put the Vite build on the page.
 *
 * `ViteManifest` reads whichever of the two things the vite plugin wrote: the
 * `hot` file while `npm run dev` runs, or `dist/.vite/manifest.json` after a build.
 * Nothing here has to know which.
 *
 * The entry names are the paths given to the plugin's `input` in vite.config.js,
 * which is what the manifest is keyed by.
 */
final class AssetHooks
{
    /**
     * The stylesheet imports the latin subset of Inter, the variable font, so one file
     * holds every weight. Its preload starts the download with the stylesheet, before
     * the browser reads the `@font-face`.
     */
    #[AsAction('wp_enqueue_scripts')]
    public function enqueue(): void
    {
        ViteManifest::fromTheme()
            ->enqueue('theme/assets/css/app.css', handle: 'demo-styles')
            ->enqueue('theme/assets/js/app.js', handle: 'demo-app', inFooter: true)
            ->preloadFonts('theme/assets/css/app.css', only: ['inter-latin-wght-normal.woff2']);
    }

    /**
     * Put the theme styles and scripts in the block editor canvas, so blocks look
     * and behave as they do on the site. WordPress loads what this action enqueues
     * inside the editor iframe, so the assets do not reach the admin interface
     * around it. The components mount again by themselves when a block renders again.
     */
    #[AsAction('enqueue_block_assets')]
    public function enqueueEditor(): void
    {
        if (!is_admin()) {
            return;
        }

        ViteManifest::fromTheme()
            ->enqueue('theme/assets/css/app.css', handle: 'demo-styles')
            ->enqueue('theme/assets/js/app.js', handle: 'demo-app', inFooter: true);
    }
}
