<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Client;
use Studiometa\Foehn\Smoke\Support\Site;

/**
 * The Twig cache of `TimberConfig::$twigCache`, against a real WordPress in the `local`
 * environment.
 *
 * The unit suite proves that the kernel adds the `timber/twig/environment/options`
 * filter and that `cache:clear` deletes the directory. Only a real site can show that
 * Timber gives the option to Twig, and that Twig writes the compiled templates in
 * `wp-content/cache/foehn/twig`.
 */

const TWIG_CACHE_CONFIG = 'theme/app/timber.local.config.php';

const TWIG_CACHE_DIRECTORY = 'web/wp-content/cache/foehn/twig';

/**
 * The compiled templates that Twig wrote, relative to the cache directory.
 *
 * @return list<string>
 */
function compiledTwigTemplates(): array
{
    $directory = Site::path(TWIG_CACHE_DIRECTORY);

    if (!is_dir($directory)) {
        return [];
    }

    $files = [];
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));

    foreach ($entries as $entry) {
        if ($entry instanceof SplFileInfo && $entry->isFile() && $entry->getExtension() === 'php') {
            $files[] = substr($entry->getPathname(), strlen($directory) + 1);
        }
    }

    return $files;
}

function twigCacheConfig(bool $enabled): void
{
    $path = Site::path(TWIG_CACHE_CONFIG);

    if (!$enabled) {
        if (is_file($path)) {
            unlink($path);
        }

        return;
    }

    copy(__DIR__ . '/fixtures/twig-cache-config.php', $path);
    Site::awaitOpcache($path);
}

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');

    twigCacheConfig(false);
    Site::run('wp foehn cache:clear');
});

afterEach(function () {
    if (!Site::isRunning()) {
        return;
    }

    twigCacheConfig(false);
    Site::run('wp foehn cache:clear');
});

it('writes no compiled template outside production by default', function () {
    $response = Client::get((string) Site::url() . '/');

    expect($response->status)->toBe(200);
    expect(compiledTwigTemplates())->toBe([]);
});

it('keeps the compiled templates with twigCache on, and cache:clear deletes them', function () {
    twigCacheConfig(true);

    $response = Client::get((string) Site::url() . '/');

    expect($response->status)->toBe(200);
    expect(compiledTwigTemplates())->not->toBe([]);

    $result = Site::run('wp foehn cache:clear');

    expect($result['status'])->toBe(0, $result['output']);
    expect($result['output'])->toContain('Twig cache cleared');
    expect(compiledTwigTemplates())->toBe([]);
});
