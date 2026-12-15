<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * `wp foehn-translate content`, `status` and `run` in a real WordPress with Polylang: each core block of
 * the allow-list is translated and parsed again to the same block structure, the translation is a draft
 * linked to its source, a second run does nothing, a change of the source makes it outdated, a person's
 * edit is never overwritten, and a run stops when another one holds the lock.
 *
 * Polylang comes from Composer, not from the starter (see PolylangTest). The package comes from CI, as for
 * TranslateStringsTest: without it, or without ddev, every test is skipped. The `fake` driver puts `[fr]`
 * before each chunk of HTML and each title, and needs no engine.
 */

const TRANSLATE_CONTENT_CONFIG = 'theme/app/translation.config.php';

const TRANSLATE_CONTENT = 'wp eval-file tests/framework-smoke/fixtures/translate-content.php';

/**
 * What became of the translation of a post, as the fixture prints it.
 *
 * @return array<string, mixed>
 */
function smokeContentCompare(int $id): array
{
    return json_decode((string) Site::wp(TRANSLATE_CONTENT . ' compare ' . $id), true);
}

beforeAll(function () {
    if (!Site::isRunning() || Site::wp(TRANSLATE_CONTENT . ' installed') !== '1') {
        return;
    }

    smokeActivatePlugin('polylang');
    copy(__DIR__ . '/fixtures/translate-content-config.php', Site::path(TRANSLATE_CONTENT_CONFIG));
    Site::wp('wp foehn discovery:clear');
    $GLOBALS['smokeContentPost'] = (int) Site::wp(TRANSLATE_CONTENT . ' setup');
});

afterAll(function () {
    if (!Site::isRunning() || Site::wp(TRANSLATE_CONTENT . ' installed') !== '1') {
        return;
    }

    Site::wp(TRANSLATE_CONTENT . ' teardown');
    if (is_file(Site::path(TRANSLATE_CONTENT_CONFIG))) {
        unlink(Site::path(TRANSLATE_CONTENT_CONFIG));
    }

    smokeUninstallPlugin('polylang');
    Site::wp('wp foehn discovery:clear');
});

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');
    Site::wp(TRANSLATE_CONTENT . ' installed') === '1'
        || $this->markTestSkipped('studiometa/foehn-translate is not installed in the starter.');
});

it('creates a draft translation with the same block structure, and stores the digests', function () {
    $result = Site::run('wp foehn-translate content --ids=' . $GLOBALS['smokeContentPost']);

    expect($result['status'])->toBe(0, $result['output']);
    expect($result['output'])->toContain('1 created');

    expect(smokeContentCompare($GLOBALS['smokeContentPost']))->toMatchArray([
        'found' => true,
        'status' => 'draft',
        'language' => 'fr',
        'title' => '[fr] Smoke translation',
        'same' => true,
        'stable' => true,
        'translated' => true,
        'alt' => true,
        'raw' => true,
        'meta' => ['_foehn_translate_ai_translated', '_foehn_translate_digest', '_foehn_translate_source_digest'],
    ]);
});

it('does nothing for a translation that is up to date', function () {
    $result = Site::run('wp foehn-translate content --ids=' . $GLOBALS['smokeContentPost']);

    expect($result['status'])->toBe(0, $result['output']);
    expect($result['output'])->toContain('0 created, 0 updated, 1 up to date');
});

it('shows the status of each language', function () {
    $result = Site::run('wp foehn-translate status --post-type=post');

    expect($result['status'])->toBe(0, $result['output']);
    expect($result['output'])->toMatch('/fr\s*\|\s*0\s*\|\s*1\s*\|\s*0\s*\|\s*0/');
});

it('updates a translation when its source changed', function () {
    Site::wp(TRANSLATE_CONTENT . ' change-source ' . $GLOBALS['smokeContentPost']);

    expect(Site::run('wp foehn-translate status --post-type=post')['output'])
        ->toContain('fr outdated: ' . $GLOBALS['smokeContentPost']);

    $result = Site::run('wp foehn-translate content --ids=' . $GLOBALS['smokeContentPost']);

    expect($result['output'])->toContain('0 created, 1 updated');
    expect(smokeContentCompare($GLOBALS['smokeContentPost']))->toMatchArray(['same' => true, 'stable' => true]);
});

it('never overwrites a translation that a person edited', function () {
    Site::wp(TRANSLATE_CONTENT . ' edit-translation ' . $GLOBALS['smokeContentPost']);
    Site::wp(TRANSLATE_CONTENT . ' change-source ' . $GLOBALS['smokeContentPost']);

    $result = Site::run('wp foehn-translate run');

    expect($result['status'])->toBe(0, $result['output']);
    expect($result['output'])->toContain('1 edited by a person');
});

it('stops when another run holds the lock', function () {
    Site::wp(TRANSLATE_CONTENT . ' lock');

    $result = Site::run('wp foehn-translate content');

    Site::wp(TRANSLATE_CONTENT . ' unlock');

    expect($result['output'])->toContain('Another translation run is in progress');
});
