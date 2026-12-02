<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * `ViteManifest::preloadFonts()`, in a page that WordPress renders.
 *
 * The unit suite proves which fonts go to `wp_preload_resources`. What only a real site
 * can show is that WordPress prints them in `<head>` before the stylesheet when a theme
 * calls the method in `wp_enqueue_scripts`, which also runs in `wp_head`, and that the
 * page cache serves the same `<head>`.
 */

/** The preload tag WordPress prints for the font of the fixture build. */
function smokeFontPreload(): string
{
    return sprintf(
        "<link rel='preload' href='%s/wp-content/mu-plugins/smoke-vite-fonts/assets/body-a1b2c3.woff2' as='font' type='font/woff2' crossorigin='anonymous' />",
        Site::url(),
    );
}

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');

    $build = Site::path('web/wp-content/mu-plugins/smoke-vite-fonts');
    is_dir($build . '/.vite') || mkdir($build . '/.vite', 0o775, true);
    file_put_contents($build . '/.vite/manifest.json', json_encode([
        'src/app.css' => [
            'file' => 'assets/app-d4e5f6.css',
            'src' => 'src/app.css',
            'isEntry' => true,
            'assets' => ['assets/body-a1b2c3.woff2', 'assets/title-g7h8i9.woff2'],
        ],
        'src/fonts/body.woff2' => ['file' => 'assets/body-a1b2c3.woff2', 'src' => 'src/fonts/body.woff2'],
        'src/fonts/title.woff2' => ['file' => 'assets/title-g7h8i9.woff2', 'src' => 'src/fonts/title.woff2'],
    ], JSON_THROW_ON_ERROR));

    copy(__DIR__ . '/fixtures/vite-preload-fonts.php', Site::path('web/wp-content/mu-plugins/smoke-vite-fonts.php'));
});

afterEach(function () {
    Site::disableCache();
    Site::clearCache();

    $build = Site::path('web/wp-content/mu-plugins/smoke-vite-fonts');
    @unlink(Site::path('web/wp-content/mu-plugins/smoke-vite-fonts.php'));
    @unlink($build . '/.vite/manifest.json');
    @rmdir($build . '/.vite');
    @rmdir($build);
});

it('prints the preload of a font in <head>, before the stylesheet', function () {
    $body = smokeGet('/')->body;
    $preload = strpos($body, smokeFontPreload());
    $stylesheet = strpos($body, "id='smoke-fonts-style-css'");

    expect($preload)->not->toBeFalse($body);
    expect($stylesheet)->not->toBeFalse();
    expect($preload)->toBeLessThan($stylesheet);
    expect($body)->not->toContain('title-g7h8i9.woff2');
});

it('serves the same preload from the page cache', function () {
    Site::enableCache();
    Site::clearCache();

    [$first, $second] = smokeGetTwice('/');

    expectCache($second, 'HIT');
    expectSameBody($first, $second, 'the cached page is not the page that was stored');
    expect($second->body)->toContain(smokeFontPreload());
});
