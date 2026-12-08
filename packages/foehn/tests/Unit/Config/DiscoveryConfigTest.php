<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\DiscoveryConfig;
use Tempest\Discovery\DiscoveryCacheStrategy;

describe('DiscoveryConfig', function () {
    it('does not cache by default', function () {
        $config = new DiscoveryConfig();

        expect($config->cacheStrategy)->toBe(DiscoveryCacheStrategy::NONE);
        expect($config->cachePath)->toBeNull();
        expect($config->isCacheEnabled())->toBeFalse();
    });

    it('caches with the full and the partial strategies', function (DiscoveryCacheStrategy $strategy) {
        $config = new DiscoveryConfig(cacheStrategy: $strategy);

        expect($config->cacheStrategy)->toBe($strategy);
        expect($config->isCacheEnabled())->toBeTrue();
    })->with([
        'full' => [DiscoveryCacheStrategy::FULL],
        'partial' => [DiscoveryCacheStrategy::PARTIAL],
    ]);

    it('uses the cache path of the project', function () {
        expect(new DiscoveryConfig(cachePath: '/custom/path')->getCachePath())->toBe('/custom/path');
    });

    it('uses a default cache path when the project sets none', function () {
        // WP_CONTENT_DIR is not defined in the tests: the path is in the temporary directory.
        expect(new DiscoveryConfig()->getCachePath())->toContain('foehn/discovery');
    });
});
