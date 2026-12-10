<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsMenu;
use Studiometa\Foehn\Discovery\MenuDiscovery;
use Tempest\Discovery\DiscoveryItems;
use Tests\Fixtures\FooterMenuFixture;
use Tests\Fixtures\MenuFixture;

beforeEach(function () {
    $this->location = testDiscoveryLocation();
    wp_stub_reset();
    bootTestContainer();
    $this->discovery = new MenuDiscovery();
});

afterEach(fn() => tearDownTestContainer());

describe('MenuDiscovery apply', function () {
    it('registers discovered menus with WordPress', function () {
        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(MenuFixture::class));
        $this->discovery->apply();

        $calls = wp_stub_get_calls('register_nav_menus');

        expect($calls)->toHaveCount(1);
        expect($calls[0]['args']['locations'])->toBe(['primary' => 'Primary Navigation']);
    });

    it('registers timber/context filter for menus', function () {
        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(MenuFixture::class));
        $this->discovery->apply();

        $filters = wp_stub_get_calls('add_filter');

        expect($filters)->toHaveCount(1);
        expect($filters[0]['args']['hook'])->toBe('timber/context');
    });

    it('registers nothing when no items discovered', function () {
        $this->discovery->apply();

        expect(wp_stub_get_calls('register_nav_menus'))->toBeEmpty();
        expect(wp_stub_get_calls('add_filter'))->toBeEmpty();
    });

    it('registers the same menus whether scanned or restored from cache', function () {
        $scanned = new MenuDiscovery();
        discoverFixture($scanned, MenuFixture::class, $this->location);

        restoreThroughCacheFile($scanned, $this->discovery)->apply();

        $calls = wp_stub_get_calls('register_nav_menus');

        expect($calls)->toHaveCount(1);
        expect($calls[0]['args']['locations'])->toBe(['primary' => 'Primary Navigation']);
    });

    it('registers multiple menus', function () {
        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(MenuFixture::class));
        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(FooterMenuFixture::class));

        $this->discovery->apply();

        $calls = wp_stub_get_calls('register_nav_menus');

        expect($calls)->toHaveCount(1);
        // By class name: FooterMenuFixture before MenuFixture, whatever the order
        // of discovery.
        expect($calls[0]['args']['locations'])->toBe([
            'footer' => 'Footer Navigation',
            'primary' => 'Primary Navigation',
        ]);
    });

    it('context filter checks has_nav_menu before adding menu', function () {
        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(MenuFixture::class));
        $this->discovery->apply();

        // Get the registered filter callback
        $filters = wp_stub_get_calls('add_filter');
        $callback = $filters[0]['args']['callback'];

        // Simulate menu not assigned
        $GLOBALS['wp_stub_nav_menus'] = ['primary' => false];
        $context = $callback([]);

        expect($context['menus'])->toBe([]);

        // Check has_nav_menu was called
        $navMenuCalls = wp_stub_get_calls('has_nav_menu');
        expect($navMenuCalls)->toHaveCount(1);
        expect($navMenuCalls[0]['args']['location'])->toBe('primary');
    });

    it('registers menu locations by order, then by class name', function () {
        $this->discovery->setItems(new DiscoveryItems()->addForLocation($this->location, [
            ['attribute' => new AsMenu(location: 'footer', description: 'Footer'), 'className' => 'App\\FooterMenu'],
            ['attribute' => new AsMenu('social', 'Social', order: 20), 'className' => 'App\\AaaSocialMenu'],
            ['attribute' => new AsMenu('primary', 'Primary', order: -1), 'className' => 'App\\PrimaryMenu'],
            ['attribute' => new AsMenu(location: 'aside', description: 'Aside'), 'className' => 'App\\AsideMenu'],
        ]));

        $this->discovery->apply();

        $calls = wp_stub_get_calls('register_nav_menus');

        expect(array_keys($calls[0]['args']['locations']))->toBe(['primary', 'aside', 'footer', 'social']);
    });

    it('skips an item that is not an array when it orders the items', function () {
        $this->discovery->setItems(new DiscoveryItems()->addForLocation($this->location, [
            'App\\NotAnItem',
            ['attribute' => new AsMenu(location: 'footer', description: 'Footer'), 'className' => 'App\\FooterMenu'],
        ]));

        $this->discovery->apply();

        $calls = wp_stub_get_calls('register_nav_menus');

        expect(array_keys($calls[0]['args']['locations']))->toBe(['footer']);
    });
});
