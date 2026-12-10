<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsBlockVariation;
use Studiometa\Foehn\Discovery\BlockVariationDiscovery;
use Tests\Fixtures\AbstractBlockStyleFixture;
use Tests\Fixtures\BlockVariationFixture;
use Tests\Fixtures\BlockVariationLaterFixture;
use Tests\Fixtures\NoAttributeFixture;

/**
 * The variations that a block type gets once the filter has run over the given list.
 *
 * @param list<array<string, mixed>> $existing
 * @return list<array<string, mixed>>
 */
function filteredBlockVariations(string $blockName, array $existing = []): array
{
    $blockType = new stdClass();
    $blockType->name = $blockName;

    return apply_filters('get_block_type_variations', $existing, $blockType);
}

beforeEach(fn() => wp_stub_reset());

describe('BlockVariationDiscovery', function () {
    it('discovers every variation declared on a class', function () {
        $discovery = new BlockVariationDiscovery();

        discoverFixture($discovery, BlockVariationFixture::class);

        $items = iterator_to_array($discovery->getItems());

        expect($items)->toHaveCount(2);
        expect($items[0]['className'])->toBe(BlockVariationFixture::class);
        expect($items[0]['attribute']->name)->toBe('card');
        expect($items[1]['attribute']->name)->toBe('testimonial');
    });

    it('ignores an abstract class', function () {
        $discovery = new BlockVariationDiscovery();

        discoverFixture($discovery, AbstractBlockStyleFixture::class);

        expect($discovery->getItems())->toHaveCount(0);
    });

    it('ignores classes without the attribute', function () {
        $discovery = new BlockVariationDiscovery();

        discoverFixture($discovery, NoAttributeFixture::class);

        expect($discovery->getItems())->toHaveCount(0);
    });

    it('adds the variations of a block after the ones it already has', function () {
        $discovery = new BlockVariationDiscovery();

        discoverFixture($discovery, BlockVariationFixture::class);
        $discovery->apply();

        $variations = filteredBlockVariations('core/group', [['name' => 'group-row', 'title' => 'Row']]);

        expect(array_column($variations, 'name'))->toBe(['group-row', 'card']);
        expect($variations[1])->toBe([
            'name' => 'card',
            'title' => 'Card',
            'description' => 'A group with a heading and a paragraph.',
            'icon' => 'id',
            'category' => 'design',
            'keywords' => ['card', 'box'],
            'attributes' => ['className' => 'card'],
            'innerBlocks' => [['core/heading', ['level' => 3]], ['core/paragraph']],
            'scope' => ['inserter', 'transform'],
            'isActive' => ['className'],
            'isDefault' => true,
        ]);
    });

    it('gives each block its own variations only', function () {
        $discovery = new BlockVariationDiscovery();

        discoverFixture($discovery, BlockVariationFixture::class);
        $discovery->apply();

        expect(filteredBlockVariations('core/quote'))->toBe([['name' => 'testimonial', 'title' => 'Testimonial']]);
        expect(filteredBlockVariations('core/paragraph'))->toBe([]);
    });

    it('orders the variations by class name, whatever the scan order', function () {
        $discovery = new BlockVariationDiscovery();

        discoverFixture($discovery, BlockVariationLaterFixture::class);
        discoverFixture($discovery, BlockVariationFixture::class);
        $discovery->apply();

        expect(array_column(filteredBlockVariations('core/group'), 'name'))->toBe(['card', 'banner']);
    });

    it('adds no filter when no variation is discovered', function () {
        new BlockVariationDiscovery()->apply();

        expect(wp_stub_get_calls('add_filter'))->toBe([]);
    });

    it('restores the attribute as an instance through a cache file', function () {
        $discovery = new BlockVariationDiscovery();

        discoverFixture($discovery, BlockVariationFixture::class);

        $restored = restoreThroughCacheFile($discovery, new BlockVariationDiscovery());
        $items = iterator_to_array($restored->getItems());

        expect($items)->toEqual(iterator_to_array($discovery->getItems()));
        expect($items[0]['attribute'])->toBeInstanceOf(AsBlockVariation::class);
        expect($items[0]['attribute']->innerBlocks)->toBe([['core/heading', ['level' => 3]], ['core/paragraph']]);
    });
});
