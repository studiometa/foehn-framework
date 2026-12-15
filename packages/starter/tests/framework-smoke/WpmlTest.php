<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * Føhn with WPML active: the adapter, the language switcher, the purge of the
 * translations of a post, a translatable setting and the query of every language.
 *
 * WPML is a paid plugin, so CI does not install it, and this file skips when it is not
 * in the starter. To run it, require WPML (`sitepress-multilingual-cms`) in the starter
 * with Composer from your own WPML account. This file activates it, does what the setup
 * wizard of WPML does (see fixtures/wpml.php) and uninstalls it afterwards. The URLs use
 * the language in a folder, none for the default language.
 */

const WPML = 'wp eval-file tests/framework-smoke/fixtures/wpml.php';

const WPML_SLUG = 'sitepress-multilingual-cms';

/**
 * Whether WPML is in the starter. Read once for the file.
 */
function wpmlInstalled(): bool
{
    static $installed = null;

    return $installed ??= Site::run('wp plugin is-installed ' . WPML_SLUG)['status'] === 0;
}

/**
 * The language switcher in the header of a page, as code => URL. Empty when the header
 * has no switcher.
 *
 * @return array<string, string>
 */
function wpmlSwitcher(string $path): array
{
    $body = smokeGet($path)->body;

    if (!preg_match('#<nav class="site-header__languages".*?</nav>#s', $body, $nav)) {
        return [];
    }

    preg_match_all('#href="([^"]*)"\s+hreflang="([^"]*)"#', $nav[0], $links, PREG_SET_ORDER);

    return array_column($links, 1, 2);
}

beforeAll(function () {
    if (!Site::isRunning() || !wpmlInstalled()) {
        return;
    }

    smokeActivatePlugin(WPML_SLUG);
    Site::wp(WPML . ' setup');
    // The paths below are those of this structure. It also flushes the rewrite rules.
    Site::wp("wp rewrite structure '/%postname%/' --hard");
    Site::enableCache();
});

afterAll(function () {
    if (!Site::isRunning() || !wpmlInstalled()) {
        return;
    }

    Site::wp(WPML . ' teardown');
    smokeUninstallPlugin(WPML_SLUG);
    Site::wp(WPML . ' categories');
    Site::wp('wp rewrite flush');
    Site::disableCache();
    Site::clearCache();
});

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');
    wpmlInstalled() || $this->markTestSkipped('WPML is not installed in the starter. CI cannot install it.');

    Site::clearCache();
});

it('turns on the WPML adapter, with the active languages of WPML', function () {
    expect(Site::wp(WPML . ' adapter'))->toBe('Studiometa\Foehn\Integrations\Wpml\Wpml');
    expect(json_decode((string) Site::wp(WPML . ' languages'), true))->toBe(['en' => 'English', 'fr' => 'Français']);
});

it('gives the translations of a post', function () {
    $translations = json_decode((string) Site::wp(WPML . ' translations'), true);

    expect(array_keys($translations))->toBe(['en', 'fr']);
});

it('links each language to the translation of a post', function () {
    $english = wpmlSwitcher('/hello-world/');
    $french = wpmlSwitcher('/fr/bonjour/');

    expect(array_keys($english))->toBe(['en', 'fr']);
    expect($english['en'])->toEndWith('/hello-world/');
    expect($english['fr'])->toEndWith('/fr/bonjour/');
    expect($french['en'] ?? null)->toEndWith('/hello-world/');
});

it('shows no switcher on a page without a translation', function () {
    $body = smokeGet('/sample-page/')->body;

    expect($body)->toContain('class="site-header"');
    expect(wpmlSwitcher('/sample-page/'))->toBe([]);
});

it('purges the translations of a saved post', function () {
    smokeWarm('/fr/bonjour/');
    expect(is_file(Site::cacheFile('/fr/bonjour/')))->toBeTrue('nothing was stored to purge');

    $id = (string) Site::wp(WPML . ' setup');
    Site::wp('wp post update ' . $id . ' --post_title="Hello world!"');

    expect(is_file(Site::cacheFile('/fr/bonjour/')))->toBeFalse('the French translation is still stored');
});

it('purges the home page of the language of an unpublished post', function () {
    smokeWarm('/fr/');
    expect(is_file(Site::cacheFile('/fr/')))->toBeTrue('nothing was stored to purge');

    $id = (string) Site::wp('wp post list --post_type=post --name=bonjour --field=ID --lang=all');
    Site::wp('wp post update ' . $id . ' --post_status=draft');

    try {
        expect(is_file(Site::cacheFile('/fr/')))->toBeFalse('the French home page is still stored');
    } finally {
        Site::wp('wp post update ' . $id . ' --post_status=publish');
    }
});

it('reads a translatable setting in each language, and the default one for an empty translation', function () {
    expect(Site::wp(WPML . ' setting en Bonjour'))->toBe('Hello');
    expect(Site::wp(WPML . ' setting fr Bonjour'))->toBe('Bonjour');
    expect(Site::wp(WPML . " setting fr ''"))->toBe('Hello');
});

it('reads the posts of every language with the query value of the adapter', function () {
    $ids = json_decode((string) Site::wp(WPML . ' index'), true);
    $translations = json_decode((string) Site::wp(WPML . ' translations'), true);

    expect($ids)->toContain($translations['en'], $translations['fr']);
});
