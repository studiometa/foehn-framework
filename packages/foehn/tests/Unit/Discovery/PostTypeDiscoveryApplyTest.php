<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Discovery\DiscoveryProblems;
use Studiometa\Foehn\Discovery\PostTypeDiscovery;
use Tempest\Discovery\DiscoveryItems;
use Tests\Fixtures\PostTypeFixture;

beforeEach(function () {
    $this->location = testDiscoveryLocation();
    wp_stub_reset();
    bootTestContainer();
    $this->discovery = new PostTypeDiscovery(new DiscoveryProblems());
});

afterEach(fn() => tearDownTestContainer());

describe('PostTypeDiscovery apply', function () {
    it('registers discovered post types with WordPress', function () {
        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(PostTypeFixture::class));
        $this->discovery->apply();

        $calls = wp_stub_get_calls('register_post_type');

        expect($calls)->toHaveCount(1);
        expect($calls[0]['args']['postType'])->toBe('project');
        expect($calls[0]['args']['args']['labels']['name'])->toBe('Projects');
        expect($calls[0]['args']['args']['labels']['singular_name'])->toBe('Project');
        expect($calls[0]['args']['args']['public'])->toBeTrue();
        expect($calls[0]['args']['args']['show_in_rest'])->toBeTrue();
    });

    it('registers Timber classmap filter', function () {
        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(PostTypeFixture::class));
        $this->discovery->apply();

        $filters = wp_stub_get_calls('add_filter');

        expect($filters)->toHaveCount(1);
        expect($filters[0]['args']['hook'])->toBe('timber/post/classmap');
    });

    it('registers nothing when no items discovered', function () {
        $this->discovery->apply();

        expect(wp_stub_get_calls('register_post_type'))->toBeEmpty();
    });

    it('registers the same post type whether scanned or restored from cache', function () {
        $scanned = new PostTypeDiscovery(new DiscoveryProblems());
        discoverFixture($scanned, PostTypeFixture::class, $this->location);

        $scanned->apply();
        $scannedArgs = wp_stub_get_calls('register_post_type')[0]['args'];

        wp_stub_reset();

        restoreThroughCacheFile($scanned, $this->discovery)->apply();

        $calls = wp_stub_get_calls('register_post_type');

        expect($calls)->toHaveCount(1)->and($calls[0]['args'])->toBe($scannedArgs);
    });

    it('registers post types by order, then by class name, across locations', function () {
        $package = testDiscoveryLocation('Package\\', __DIR__);
        $item = static fn(AsPostType $attribute, string $className): array => [
            'attribute' => $attribute,
            'className' => $className,
            'implementsConfig' => false,
        ];

        $this->discovery->setItems(
            new DiscoveryItems()
                ->addForLocation($package, [
                    $item(new AsPostType(name: 'package_late', order: 10), 'Package\\Late'),
                    $item(new AsPostType(name: 'package_default'), 'Package\\Default'),
                ])
                ->addForLocation($this->location, [
                    $item(new AsPostType(name: 'zebra'), 'App\\Zebra'),
                    $item(new AsPostType(name: 'first', order: -5), 'App\\First'),
                    $item(new AsPostType(name: 'alpha'), 'App\\Alpha'),
                ]),
        );

        $this->discovery->apply();

        expect(array_map(
            static fn(array $call): string => $call['args']['postType'],
            wp_stub_get_calls('register_post_type'),
        ))->toBe(['first', 'alpha', 'zebra', 'package_default', 'package_late']);
    });
});
