<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * The eagerness of the speculation rules, while the page cache is on.
 *
 * The unit suite proves the filter on stubs. Only a real site shows that WordPress
 * calls it, and that the value reaches the configuration that WordPress prints.
 */

const SPECULATION_EAGERNESS = "wp eval 'echo wp_get_speculation_rules_configuration()[\"eagerness\"] ?? \"off\";'";

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');
});

afterEach(function () {
    if (Site::isRunning()) {
        Site::disableCache();
        Site::clearCache();
    }
});

it('prefetches with the eagerness of the page cache while the cache is on', function () {
    Site::enableCache();

    expect(Site::wp(SPECULATION_EAGERNESS))->toBe('moderate');
});

it('keeps the default of WordPress while the cache is off', function () {
    Site::disableCache();

    expect(Site::wp(SPECULATION_EAGERNESS))->toBe('conservative');
});

it('leaves WordPress alone when the configuration says null', function () {
    Site::enableCache(['speculationEagerness' => 'null']);

    expect(Site::wp(SPECULATION_EAGERNESS))->toBe('conservative');
});
