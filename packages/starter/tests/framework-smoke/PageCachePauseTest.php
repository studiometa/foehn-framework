<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * The page cache paused during a bulk write.
 *
 * The unit suite proves the pause on stubs. Only a real site shows that the `save_post`
 * hook of WordPress reaches the paused Purger of the container, that the pause and
 * resume actions are registered, and what the stored files look like after the process
 * ends: the purges of `shutdown` run too.
 */

const PAGE_CACHE_PAUSE = 'wp eval-file tests/framework-smoke/fixtures/page-cache-pause.php';

beforeAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    // A page of this file's own, so the test does not depend on the content of the site.
    $GLOBALS['foehn_smoke_pause_page'] = (int) Site::wp(
        'wp post create --post_type=page --post_status=publish --post_name=pause-smoke --post_title="Pause smoke" --porcelain',
    );
    Site::enableCache();
});

afterAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    Site::wp('wp post delete ' . (int) $GLOBALS['foehn_smoke_pause_page'] . ' --force');
    Site::disableCache();
    Site::clearCache();
});

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');

    Site::clearCache();
    smokeWarm('/pause-smoke/');
    smokeWarm('/sample-page/');
    expect(is_file(Site::cacheFile('/pause-smoke/')))->toBeTrue('nothing was stored to purge');
    expect(is_file(Site::cacheFile('/sample-page/')))->toBeTrue('nothing was stored to purge');
});

it('empties the whole cache on resume, after an edit made while paused', function () {
    $output = Site::wp(PAGE_CACHE_PAUSE . ' actions ' . (int) $GLOBALS['foehn_smoke_pause_page']);

    expect($output)->toBe('paused');
    expect(is_file(Site::cacheFile('/pause-smoke/')))->toBeFalse('the edited page is still stored');
    // A page the edit does not purge: only a full flush removes it.
    expect(is_file(Site::cacheFile('/sample-page/')))->toBeFalse('the cache was not emptied');
});

it('records an edit and purges nothing without a commit', function () {
    $output = Site::wp(PAGE_CACHE_PAUSE . ' no-commit ' . (int) $GLOBALS['foehn_smoke_pause_page']);

    expect($output)->toBe('changed');
    expect(is_file(Site::cacheFile('/pause-smoke/')))->toBeTrue('the edited page was purged');
});
