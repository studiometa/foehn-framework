<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * The `blockHooks` argument of `#[AsBlock]`, against a real WordPress.
 *
 * The unit suite proves that `register_block_type()` gets `block_hooks`. Only a real
 * site shows that WordPress keeps them on the block type and inserts the block in post
 * content. The starter ships no block, so this file copies one in and removes it
 * afterwards.
 */

const BLOCK_HOOKS_FIXTURE = 'theme/app/Blocks/SmokeHookedBlock.php';

function blockHooksCleanUp(): void
{
    if (is_file(Site::path(BLOCK_HOOKS_FIXTURE))) {
        unlink(Site::path(BLOCK_HOOKS_FIXTURE));
    }

    $directory = Site::path('theme/app/Blocks');

    if (is_dir($directory) && (scandir($directory) ?: []) === ['.', '..']) {
        rmdir($directory);
    }
}

beforeAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    blockHooksCleanUp();

    if (!is_dir(Site::path('theme/app/Blocks'))) {
        mkdir(Site::path('theme/app/Blocks'), 0o755, true);
    }

    copy(__DIR__ . '/fixtures/SmokeHookedBlock.php', Site::path(BLOCK_HOOKS_FIXTURE));
    Site::wp('wp foehn discovery:clear');
});

afterAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    blockHooksCleanUp();
    Site::wp('wp foehn discovery:clear');
});

beforeEach(
    fn() => Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.'),
);

it('gives the block hooks to the block type', function () {
    $hooks = Site::wp(
        "wp eval 'echo wp_json_encode(WP_Block_Type_Registry::get_instance()->get_registered(\"smoke/hooked\")?->block_hooks);'",
    );

    expect($hooks)->toBe('{"core\/separator":"after"}');
});

it('inserts the hooked block after its anchor block in post content', function () {
    $html = (string) Site::wp('wp eval-file tests/framework-smoke/fixtures/block-hooks.php');

    expect($html)->toMatch('/<hr[^>]*wp-block-separator[^>]*>.*smoke-hooked-block/');
});
