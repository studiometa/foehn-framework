<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Client;
use Studiometa\Foehn\Smoke\Support\Site;

/**
 * `#[AsBlockStyle]` and `#[AsBlockVariation]` on core blocks, against a real WordPress.
 *
 * The unit suite proves the calls and the filter on stubs. Only a real site shows that
 * WordPress keeps the styles in its registry, gives the variation to the editor, and
 * prints the inline style of a style on a page with the block. The starter ships no
 * such class, so this file copies one in and removes it afterwards.
 */

const BLOCK_LOOKS_FIXTURE = 'theme/app/Blocks/SmokeBlockLooks.php';

function blockLooksCleanUp(): void
{
    if (is_file(Site::path(BLOCK_LOOKS_FIXTURE))) {
        unlink(Site::path(BLOCK_LOOKS_FIXTURE));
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

    blockLooksCleanUp();

    if (!is_dir(Site::path('theme/app/Blocks'))) {
        mkdir(Site::path('theme/app/Blocks'), 0o755, true);
    }

    copy(__DIR__ . '/fixtures/SmokeBlockLooks.php', Site::path(BLOCK_LOOKS_FIXTURE));
    Site::wp('wp foehn discovery:clear');
});

afterAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    if (isset($GLOBALS['foehn_smoke_block_looks_page'])) {
        Site::wp('wp post delete ' . (int) $GLOBALS['foehn_smoke_block_looks_page'] . ' --force');
    }

    blockLooksCleanUp();
    Site::wp('wp foehn discovery:clear');
});

beforeEach(
    fn() => Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.'),
);

it('registers the block style on each of its core blocks', function () {
    $looks = json_decode((string) Site::wp('wp eval-file tests/framework-smoke/fixtures/block-looks.php'), true);

    expect($looks['image']['name'] ?? null)->toBe('smoke-framed');
    expect($looks['image']['label'] ?? null)->toBe('Smoke framed');
    expect($looks['image']['inline_style'] ?? null)->toBe('.is-style-smoke-framed { outline: 1px solid; }');
    expect($looks['gallery'] ?? null)->toBeTrue();
});

it('gives the block variation to the editor', function () {
    $looks = json_decode((string) Site::wp('wp eval-file tests/framework-smoke/fixtures/block-looks.php'), true);

    expect($looks['variation'] ?? null)->toBe([
        'name' => 'smoke-card',
        'title' => 'Smoke card',
        'attributes' => ['className' => 'smoke-card'],
        'innerBlocks' => [['core/paragraph']],
        'isActive' => ['className'],
    ]);
});

it('prints the inline style of the block style on a page with the block', function () {
    $id = (string) Site::wp(
        'wp post create --post_type=page --post_status=publish --post_title="Smoke block looks" --porcelain '
        . '--post_content=\'<!-- wp:image {"className":"is-style-smoke-framed"} --><figure class="wp-block-image is-style-smoke-framed"><img src="/smoke.jpg" alt=""/></figure><!-- /wp:image -->\'',
    );
    expect($id)->toMatch('/^\d+$/', "the page was not created: {$id}");
    $GLOBALS['foehn_smoke_block_looks_page'] = (int) $id;

    // `/?page_id=` redirects to the permalink, and the smoke client does not follow
    // redirects: request the permalink itself.
    $page = Client::get((string) Site::wp("wp post list --post_type=page --post__in={$id} --field=url"));

    expect($page->body)->toContain('.is-style-smoke-framed { outline: 1px solid; }');
});
