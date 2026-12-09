<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * A block that `make:block` or `make:acf-block` makes renders its template with no edit.
 *
 * The unit suites prove the code that the commands write. Only a real site shows that
 * the class resolves from the container with its view engine, and that its `render()`
 * gives the markup of `templates/blocks/<name>.twig`. The file runs the commands for
 * real, writes the two templates, and removes everything afterwards.
 */

/** The files this test writes in the starter, relative to it. */
const MADE_BLOCK_FILES = [
    'theme/app/Blocks/SmokeMadeBlock.php',
    'theme/app/Blocks/SmokeAcfMadeBlock.php',
    'theme/templates/blocks/smoke-made.twig',
    'theme/templates/blocks/smoke-acf-made.twig',
];

/**
 * Remove what the file wrote, and the folders that it made when they are empty.
 */
function madeBlocksCleanUp(): void
{
    foreach (MADE_BLOCK_FILES as $file) {
        if (is_file(Site::path($file))) {
            unlink(Site::path($file));
        }
    }

    foreach (['theme/app/Blocks', 'theme/templates/blocks'] as $directory) {
        if (is_dir(Site::path($directory)) && (scandir(Site::path($directory)) ?: []) === ['.', '..']) {
            rmdir(Site::path($directory));
        }
    }
}

/**
 * Write the template of a block, as the note of the command asks.
 */
function madeBlockTemplate(string $name, string $contents): void
{
    $path = Site::path('theme/templates/blocks/' . $name . '.twig');

    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0o755, true);
    }

    file_put_contents($path, $contents);
}

beforeAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    madeBlocksCleanUp();
});

afterAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    madeBlocksCleanUp();
    Site::wp('wp foehn discovery:clear');
});

beforeEach(
    fn() => Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.'),
);

it('renders the template of a block that make:block made', function () {
    $made = Site::run('wp foehn make:block smoke-made < /dev/null');

    expect($made['status'])->toBe(0, $made['output']);
    expect(Site::path('theme/app/Blocks/SmokeMadeBlock.php'))->toBeFile();

    madeBlockTemplate('smoke-made', '<p class="smoke-made">{{ title }}</p>');
    Site::wp('wp foehn discovery:clear');

    $html = (string) Site::wp('wp eval-file tests/framework-smoke/fixtures/made-block.php');

    expect($html)->toContain('<p class="smoke-made')->toContain('Made by make:block');
});

it('renders the template of a block that make:acf-block made', function () {
    if (!is_dir(Site::path('vendor/studiometa/foehn-acf'))) {
        $this->markTestSkipped('studiometa/foehn-acf is not installed in the starter. CI installs it for this suite.');
    }

    $made = Site::run('wp foehn-acf make:acf-block smoke-acf-made < /dev/null');

    expect($made['status'])->toBe(0, $made['output']);
    expect(Site::path('theme/app/Blocks/SmokeAcfMadeBlock.php'))->toBeFile();

    madeBlockTemplate('smoke-acf-made', '<p class="smoke-acf-made">{{ block_name }}</p>');
    Site::wp('wp foehn discovery:clear');

    $html = (string) Site::wp('wp eval-file tests/framework-smoke/fixtures/made-acf-block.php');

    expect($html)->toContain('<p class="smoke-acf-made')->toContain('>acf/smoke-acf-made</p>');
});
