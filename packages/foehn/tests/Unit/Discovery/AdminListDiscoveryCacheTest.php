<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsAdminColumn;
use Studiometa\Foehn\Attributes\AsAdminFilter;
use Studiometa\Foehn\Discovery\AdminListDiscovery;
use Studiometa\Foehn\Discovery\DiscoveryProblems;
use Tests\Fixtures\AdminList\Product;

beforeEach(function () {
    wp_stub_reset();

    $this->location = testDiscoveryLocation();
    $this->discovery = new AdminListDiscovery(new DiscoveryProblems());
});

describe('AdminListDiscovery caching', function () {
    it('restores every item unchanged through a cache file', function () {
        discoverFixture($this->discovery, Product::class, $this->location);

        $restored = restoreThroughCacheFile($this->discovery, new AdminListDiscovery(new DiscoveryProblems()));

        expect(iterator_to_array($restored->getItems()))->toEqual(iterator_to_array($this->discovery->getItems()));
    });

    it('restores the attributes as instances, with their options', function () {
        discoverFixture($this->discovery, Product::class, $this->location);

        $items = restoreThroughCacheFile($this->discovery, new AdminListDiscovery(new DiscoveryProblems()))
            ->getItems()
            ->getForLocation($this->location);

        expect($items[0]['attribute'])->toBeInstanceOf(AsAdminColumn::class);
        expect($items[0]['postType'])->toBe('product');
        expect($items[4]['attribute'])->toBeInstanceOf(AsAdminFilter::class);
        expect($items[4]['attribute']->options)->toBe(['red' => 'Red', 'blue' => 'Blue <i>']);
    });

    it('adds the hooks from the cache without reflecting the class again', function () {
        $GLOBALS['wp_stub_is_admin'] = true;
        discoverFixture($this->discovery, Product::class, $this->location);

        restoreThroughCacheFile($this->discovery, new AdminListDiscovery(new DiscoveryProblems()))->apply();

        expect(wp_stub_get_calls('add_filter'))->toHaveCount(2);
        expect(wp_stub_get_calls('add_action'))->toHaveCount(3);
    });
});
