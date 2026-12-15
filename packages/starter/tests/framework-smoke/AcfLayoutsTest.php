<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * `flexible()` renders the rows of a flexible content field with the classes of their layouts.
 *
 * The unit suite proves the renderer on stubs. Only a real site shows that discovery
 * finds an #[AsAcfLayout] class and an #[AsAcfBlock] class in the theme, that the
 * Twig function of studiometa/foehn-acf is in the Twig environment of Timber, and
 * that each row renders its own template: a layout with the keys of its layout, a
 * block with the keys of a block, and a flexible content field inside a layout. The
 * file writes the two classes and their templates, renders with and without the
 * discovery cache, and removes everything afterwards.
 */

/** Where the classes of the fixtures go in the starter, relative to it. */
const ACF_LAYOUT_CLASSES = [
    'tests/framework-smoke/fixtures/acf-layouts/SmokeQuoteLayout.php' => 'theme/app/Layouts/SmokeQuoteLayout.php',
    'tests/framework-smoke/fixtures/acf-layouts/SmokeBannerBlock.php' => 'theme/app/Blocks/SmokeBannerBlock.php',
];

/** The templates of the fixtures, relative to the starter. */
const ACF_LAYOUT_TEMPLATES = [
    'theme/templates/flexible/smoke_quote.twig' => '<blockquote class="smoke-quote" data-row="{{ layout_name }}-{{ layout_index }}">{{ text }}{{ flexible(items) }}</blockquote>',
    'theme/templates/blocks/smoke-banner.twig' => '<p class="smoke-banner" id="{{ block_id }}">{{ block_name }}:{{ title }}</p>',
];

/**
 * Remove what the file wrote, and the folders that it made when they are empty.
 */
function acfLayoutsCleanUp(): void
{
    foreach ([...array_values(ACF_LAYOUT_CLASSES), ...array_keys(ACF_LAYOUT_TEMPLATES)] as $file) {
        if (is_file(Site::path($file))) {
            unlink(Site::path($file));
        }
    }

    foreach (['theme/app/Layouts', 'theme/app/Blocks', 'theme/templates/flexible', 'theme/templates/blocks'] as $dir) {
        if (is_dir(Site::path($dir)) && (scandir(Site::path($dir)) ?: []) === ['.', '..']) {
            rmdir(Site::path($dir));
        }
    }
}

/**
 * Write a file of the starter, and its folder.
 */
function acfLayoutsWrite(string $relative, string $contents): void
{
    $path = Site::path($relative);

    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0o755, true);
    }

    file_put_contents($path, $contents);
}

/**
 * What the fixture prints: the layouts of the built field, and the rendered rows.
 *
 * @return array{layouts: array<string, string>, html: string}
 */
function acfLayoutsRender(): array
{
    $output = (string) Site::wp('wp eval-file tests/framework-smoke/fixtures/acf-flexible.php');

    /** @var array{layouts: array<string, string>, html: string} */
    return json_decode($output, true, flags: JSON_THROW_ON_ERROR);
}

beforeAll(function () {
    if (!Site::isRunning() || !is_dir(Site::path('vendor/studiometa/foehn-acf'))) {
        return;
    }

    acfLayoutsCleanUp();

    foreach (ACF_LAYOUT_CLASSES as $fixture => $target) {
        acfLayoutsWrite($target, (string) file_get_contents(Site::path($fixture)));
    }

    foreach (ACF_LAYOUT_TEMPLATES as $template => $contents) {
        acfLayoutsWrite($template, $contents);
    }

    Site::wp('wp foehn discovery:clear');
});

afterAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    acfLayoutsCleanUp();
    Site::wp('wp foehn discovery:clear');
});

beforeEach(function () {
    if (!Site::isRunning()) {
        $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');
    }

    if (!is_dir(Site::path('vendor/studiometa/foehn-acf'))) {
        $this->markTestSkipped('studiometa/foehn-acf is not installed in the starter. CI installs it for this suite.');
    }
});

it('names and labels the layouts of a flexible content field after their attributes', function () {
    expect(acfLayoutsRender()['layouts'])->toBe([
        'smoke_quote' => 'Smoke quote',
        'smoke-banner' => 'Smoke banner',
    ]);
});

it('renders each row with the template of its layout, and skips a row with no class', function () {
    $html = acfLayoutsRender()['html'];

    expect($html)
        ->toContain('<blockquote class="smoke-quote" data-row="smoke_quote-0">A QUOTE')
        ->toContain('<p class="smoke-banner" id="layout-3">acf/smoke-banner:Top banner</p>')
        ->not->toContain('no-such-layout');
});

it('renders a flexible content field inside a layout, with an ACF block as its layout', function () {
    expect(acfLayoutsRender()['html'])->toContain(
        'A QUOTE<p class="smoke-banner" id="layout-2">acf/smoke-banner:Nested banner</p></blockquote>',
    );
});

it('renders the same rows from the discovery cache', function () {
    $fresh = acfLayoutsRender();

    Site::wp('wp foehn discovery:generate');

    try {
        expect(acfLayoutsRender())->toBe($fresh);
    } finally {
        Site::wp('wp foehn discovery:clear');
    }
});
