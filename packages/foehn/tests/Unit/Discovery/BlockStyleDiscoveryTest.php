<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsBlockStyle;
use Studiometa\Foehn\Discovery\BlockStyleDiscovery;
use Tests\Fixtures\AbstractBlockStyleFixture;
use Tests\Fixtures\BlockStyleFixture;
use Tests\Fixtures\NoAttributeFixture;

beforeEach(fn() => wp_stub_reset());

describe('BlockStyleDiscovery', function () {
    it('discovers every style declared on a class', function () {
        $discovery = new BlockStyleDiscovery();

        discoverFixture($discovery, BlockStyleFixture::class);

        $items = iterator_to_array($discovery->getItems());

        expect($items)->toHaveCount(2);
        expect($items[0]['className'])->toBe(BlockStyleFixture::class);
        expect($items[0]['attribute']->name)->toBe('polaroid');
        expect($items[1]['attribute']->name)->toBe('serif');
    });

    it('ignores an abstract class', function () {
        $discovery = new BlockStyleDiscovery();

        discoverFixture($discovery, AbstractBlockStyleFixture::class);

        expect($discovery->getItems())->toHaveCount(0);
    });

    it('ignores classes without the attribute', function () {
        $discovery = new BlockStyleDiscovery();

        discoverFixture($discovery, NoAttributeFixture::class);

        expect($discovery->getItems())->toHaveCount(0);
    });

    it('registers a style with its name and label only when nothing else is set', function () {
        $discovery = new BlockStyleDiscovery();

        discoverFixture($discovery, BlockStyleFixture::class);
        $discovery->apply();

        expect(wp_stub_get_calls('register_block_style')[0]['args'])->toBe([
            'blockName' => 'core/image',
            'styleProperties' => ['name' => 'polaroid', 'label' => 'Polaroid'],
        ]);
    });

    it('registers a style for each of its blocks, with every property that is set', function () {
        $discovery = new BlockStyleDiscovery();

        discoverFixture($discovery, BlockStyleFixture::class);
        $discovery->apply();

        $calls = array_slice(wp_stub_get_calls('register_block_style'), 1);
        $properties = [
            'name' => 'serif',
            'label' => 'Serif',
            'is_default' => true,
            'inline_style' => '.is-style-serif { font-family: serif; }',
            'style_handle' => 'acme-serif',
            'style_data' => ['typography' => ['fontFamily' => 'serif']],
        ];

        expect(array_column(array_column($calls, 'args'), 'blockName'))->toBe(['core/quote', 'core/pullquote']);
        expect($calls[0]['args']['styleProperties'])->toBe($properties);
        expect($calls[1]['args']['styleProperties'])->toBe($properties);
    });

    it('registers nothing when no style is discovered', function () {
        new BlockStyleDiscovery()->apply();

        expect(wp_stub_get_calls('register_block_style'))->toBe([]);
    });

    it('restores the attribute as an instance through a cache file', function () {
        $discovery = new BlockStyleDiscovery();

        discoverFixture($discovery, BlockStyleFixture::class);

        $restored = restoreThroughCacheFile($discovery, new BlockStyleDiscovery());
        $items = iterator_to_array($restored->getItems());

        expect($items)->toEqual(iterator_to_array($discovery->getItems()));
        expect($items[1]['attribute'])->toBeInstanceOf(AsBlockStyle::class);
        expect($items[1]['attribute']->styleData)->toBe(['typography' => ['fontFamily' => 'serif']]);
    });
});
