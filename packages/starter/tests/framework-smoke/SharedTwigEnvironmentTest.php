<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Client;
use Studiometa\Foehn\Smoke\Support\Site;

/**
 * The shared Twig environment of `TimberConfig::$shareTwigEnvironment`, against a real
 * WordPress. The second test needs Timber 2.6 or later.
 *
 * The unit suite proves that the kernel adds the `timber/twig/environment/shared`
 * filter. Only a real site can show that Timber reads it and builds one environment
 * for two renders, that the Twig functions of Føhn, which it adds on `timber/twig`
 * at boot, still work in that environment, and that the `@svg` namespace of
 * studiometa/ui (`StudiometaUi`) reaches the loader Timber builds for each render.
 */

const SHARED_TWIG_CONFIG = 'theme/app/timber.local.config.php';

function sharedTwigConfig(bool $enabled): void
{
    $path = Site::path(SHARED_TWIG_CONFIG);

    if (!$enabled) {
        if (is_file($path)) {
            unlink($path);
        }

        return;
    }

    copy(__DIR__ . '/fixtures/timber-shared-config.php', $path);
    Site::awaitOpcache($path);
}

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');

    sharedTwigConfig(false);
});

afterEach(function () {
    if (!Site::isRunning()) {
        return;
    }

    sharedTwigConfig(false);
});

it('builds a Twig environment for each render by default', function () {
    expect(Site::wp('wp eval-file tests/framework-smoke/fixtures/twig-environment-builds.php'))
        ->toBe('builds=2 icons=1 ui=1');
});

it('builds one Twig environment for two renders with shareTwigEnvironment on', function () {
    // Føhn accepts Timber 2.5, where the filter does not exist and the option has no effect.
    $version = (string) Site::wp("wp eval 'echo \\Timber\\Timber::VERSION;'");
    version_compare($version, '2.6.0', '<')
        && $this->markTestSkipped("Timber {$version} has no shared Twig environment.");

    sharedTwigConfig(true);

    expect(Site::wp('wp eval-file tests/framework-smoke/fixtures/twig-environment-builds.php'))
        ->toBe('builds=1 icons=1 ui=1');

    $response = Client::get((string) Site::url() . '/');

    expect($response->status)->toBe(200);
});
