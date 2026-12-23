<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Client;
use Studiometa\Foehn\Smoke\Support\Site;

/**
 * Føhn with Polylang active: the language switcher, the purge of the translations of a
 * post, a translatable setting, and the image URLs of a page in another language.
 *
 * The switcher is read from the header of the starter, over HTTP: Polylang finds the
 * same page in another language only in a front-end request, not in WP-CLI.
 *
 * Polylang comes from Composer, not from the starter, which does not ship it. CI requires
 * it in the starter before the suite (see the integration-starter job). This file
 * activates it with smokeActivatePlugin() and uninstalls it afterwards. The URLs use the
 * default mode of Polylang: the language in a folder, none for the default language.
 */

const POLYLANG = 'wp eval-file tests/framework-smoke/fixtures/polylang.php';

const POLYLANG_POST_TYPE = 'web/wp-content/mu-plugins/smoke-polylang-post-type.php';

const POLYLANG_IMAGE = 'wp eval-file tests/framework-smoke/fixtures/polylang-image.php';

const POLYLANG_IMAGE_HOOKS = 'web/wp-content/mu-plugins/smoke-polylang-image-hooks.php';

/**
 * The language switcher in the header of a page, as code => URL. Empty when the header
 * has no switcher.
 *
 * @return array<string, string>
 */
function polylangSwitcher(string $path): array
{
    $body = smokeGet($path)->body;

    if (!preg_match('#<nav class="site-header__languages".*?</nav>#s', $body, $nav)) {
        return [];
    }

    preg_match_all('#href="([^"]*)"\s+hreflang="([^"]*)"#', $nav[0], $links, PREG_SET_ORDER);

    return array_column($links, 1, 2);
}

beforeAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    smokeActivatePlugin('polylang');
    copy(__DIR__ . '/fixtures/polylang-post-type.php', Site::path(POLYLANG_POST_TYPE));
    copy(__DIR__ . '/fixtures/polylang-image-hooks.php', Site::path(POLYLANG_IMAGE_HOOKS));
    Site::wp(POLYLANG . ' setup');
    Site::wp(POLYLANG_IMAGE . ' setup');
    // The paths below are those of this structure. It also flushes the rewrite rules.
    Site::wp("wp rewrite structure '/%postname%/' --hard");
    Site::enableCache();
});

afterAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    Site::wp(POLYLANG_IMAGE . ' teardown');
    Site::wp(POLYLANG . ' teardown');
    foreach ([POLYLANG_POST_TYPE, POLYLANG_IMAGE_HOOKS] as $muPlugin) {
        if (is_file(Site::path($muPlugin))) {
            unlink(Site::path($muPlugin));
        }
    }

    smokeUninstallPlugin('polylang');
    Site::wp('wp rewrite flush');
    Site::disableCache();
    Site::clearCache();
});

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');

    Site::clearCache();
});

it('links each language to the translation of a post', function () {
    $switcher = polylangSwitcher('/hello-world/');

    expect(array_keys($switcher))->toBe(['en', 'fr']);
    expect($switcher['en'])->toEndWith('/hello-world/');
    expect($switcher['fr'])->toEndWith('/fr/bonjour/');
});

it('links each language to the same post type archive', function () {
    $english = polylangSwitcher('/smoke-projects/');
    $french = polylangSwitcher('/fr/smoke-projects/');

    expect($english['fr'] ?? null)->toEndWith('/fr/smoke-projects/');
    expect($french['en'] ?? null)->toEndWith('/smoke-projects/')->not->toEndWith('/fr/smoke-projects/');
});

it('prints the labels of the theme in the language of the page', function () {
    expect(smokeGet('/hello-world/')->body)->toContain('>Skip to content<');
    expect(smokeGet('/fr/bonjour/')->body)->toContain('>Aller au contenu<');
});

it('shows no switcher on a page without a translation', function () {
    $body = smokeGet('/sample-page/')->body;

    expect($body)->toContain('class="site-header"');
    expect(polylangSwitcher('/sample-page/'))->toBe([]);
});

it('writes the language and the links of posts, and reads them whatever their status', function () {
    $result = json_decode((string) Site::wp(POLYLANG . ' writer'), true);

    expect($result['language'] ?? null)->toBe('fr');
    expect($result['all'] ?? null)->toBe($result['ids'] ?? false);
    expect($result['published'] ?? null)->toBe([]);
});

it('purges the translations of a saved post', function () {
    smokeWarm('/fr/bonjour/');
    expect(is_file(Site::cacheFile('/fr/bonjour/')))->toBeTrue('nothing was stored to purge');

    $id = (string) Site::wp(POLYLANG . ' setup');
    Site::wp('wp post update ' . $id . ' --post_title="Hello world!"');

    expect(is_file(Site::cacheFile('/fr/bonjour/')))->toBeFalse('the French translation is still stored');
});

it('purges the home page of the language of an unpublished post', function () {
    smokeWarm('/fr/');
    expect(is_file(Site::cacheFile('/fr/')))->toBeTrue('nothing was stored to purge');

    $id = (string) Site::wp('wp post list --post_type=post --name=bonjour --field=ID');
    Site::wp('wp post update ' . $id . ' --post_status=draft');

    try {
        expect(is_file(Site::cacheFile('/fr/')))->toBeFalse('the French home page is still stored');
    } finally {
        Site::wp('wp post update ' . $id . ' --post_status=publish');
    }
});

it('reads a translatable setting in each language, and the default one for an empty translation', function () {
    expect(Site::wp(POLYLANG . ' setting en Bonjour'))->toBe('Hello');
    expect(Site::wp(POLYLANG . ' setting fr Bonjour'))->toBe('Bonjour');
    expect(Site::wp(POLYLANG . " setting fr ''"))->toBe('Hello');
});

// A route of #[AsRewriteRule] also answers under the prefix of a language. Without the
// copy of the rule, WordPress answers with the HTML of its 404 page.
it('answers a route under the prefix of a language', function () {
    $root = smokeGet('/_image/foehn-smoke-language/missing.jpg')->header('content-type');

    expect($root)->not->toStartWith('text/html');
    expect(smokeGet('/fr/_image/foehn-smoke-language/missing.jpg')->header('content-type'))->toBe($root);
});

// The route of the images is at the root of the site, in every language. It answers with
// an image, or with a text 404 when league/glide is not installed, as in the starter.
it('links the images of a page in another language to the route at the root', function () {
    preg_match(
        '#<img[^>]+src="([^"]*/_image/foehn-smoke-language/photo\.jpg[^"]*)"#',
        smokeGet('/fr/bonjour/')->body,
        $image,
    );

    expect($image[1] ?? null)->toStartWith(Site::url() . '/_image/foehn-smoke-language/photo.jpg?');
    expect(Client::get(html_entity_decode($image[1]))->header('content-type'))->not->toStartWith('text/html');
});
