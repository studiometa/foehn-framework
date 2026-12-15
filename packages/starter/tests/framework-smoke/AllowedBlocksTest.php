<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * The lists of `AllowedBlocksConfig`, through the `allowed_block_types_all` filter of a
 * real WordPress.
 *
 * The unit suite runs the filter against a stub registry. Only a real site shows that
 * WordPress calls it with the editor context of the post, that the page template comes
 * from the meta of the post, and that `core/*` expands to the blocks core registers.
 */

const ALLOWED_BLOCKS_CONFIG = 'theme/app/allowed-blocks.local.config.php';

/**
 * Add or remove the config file. The boot cache keeps the list of config files while
 * the discovery cache is on, so the cache is cleared after a new file, and before a
 * file is removed: WordPress requires each file of the list, so it cannot boot, and
 * clear the cache, while the list has a file that does not exist.
 */
function allowedBlocksConfig(bool $enabled): void
{
    $path = Site::path(ALLOWED_BLOCKS_CONFIG);

    if ($enabled) {
        copy(__DIR__ . '/fixtures/allowed-blocks-config.php', $path);
        Site::awaitOpcache($path);
        Site::wp('wp foehn discovery:clear');

        return;
    }

    if (is_file($path)) {
        Site::wp('wp foehn discovery:clear');
        unlink($path);
    }
}

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');

    allowedBlocksConfig(false);
});

afterEach(function () {
    if (!Site::isRunning()) {
        return;
    }

    allowedBlocksConfig(false);
});

it('offers all the blocks with no config', function () {
    expect(Site::wp('wp eval-file tests/framework-smoke/fixtures/allowed-blocks.php'))
        ->toBe('post=all page=0 template=all site=all');
});

it('offers the list of the page template, else of the post type, else the global list', function () {
    allowedBlocksConfig(true);

    expect(Site::wp('wp eval-file tests/framework-smoke/fixtures/allowed-blocks.php'))
        ->toBe('post=core/paragraph,core/heading page=1 template=core/paragraph site=all');
});
