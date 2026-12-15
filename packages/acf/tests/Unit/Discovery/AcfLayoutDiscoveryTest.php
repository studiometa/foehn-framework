<?php

declare(strict_types=1);

use Studiometa\Foehn\Acf\Layouts\AcfLayoutRegistry;
use Studiometa\Foehn\Attributes\AsAcfBlock;
use Studiometa\Foehn\Attributes\AsAcfLayout;
use Studiometa\Foehn\Discovery\AcfLayoutDiscovery;
use Studiometa\Foehn\Discovery\DiscoveryProblems;
use Tests\Fixtures\AcfBlockFixture;
use Tests\Fixtures\AcfLayoutFixture;
use Tests\Fixtures\InvalidAcfBlockFixture;
use Tests\Fixtures\InvalidAcfLayoutFixture;
use Tests\Fixtures\NoAttributeFixture;

beforeEach(function () {
    $this->location = testDiscoveryLocation();
    $this->registry = new AcfLayoutRegistry();
    $this->discovery = new AcfLayoutDiscovery($this->registry, new DiscoveryProblems());
});

describe('AcfLayoutDiscovery', function () {
    it('discovers #[AsAcfLayout] classes', function () {
        discoverFixture($this->discovery, AcfLayoutFixture::class, $this->location);

        $items = iterator_to_array($this->discovery->getItems());

        expect($items)->toHaveCount(1);
        expect($items[0]['className'])->toBe(AcfLayoutFixture::class);
        expect($items[0]['attribute'])->toBeInstanceOf(AsAcfLayout::class);
        expect($items[0]['attribute']->name)->toBe('quote');
    });

    it('discovers #[AsAcfBlock] classes, which can be layouts too', function () {
        discoverFixture($this->discovery, AcfBlockFixture::class, $this->location);

        $items = iterator_to_array($this->discovery->getItems());

        expect($items)->toHaveCount(1);
        expect($items[0]['attribute'])->toBeInstanceOf(AsAcfBlock::class);
    });

    it('ignores classes with neither attribute', function () {
        discoverFixture($this->discovery, NoAttributeFixture::class, $this->location);

        expect($this->discovery->getItems())->toHaveCount(0);
    });

    it('reports an #[AsAcfLayout] class that does not implement AcfLayoutInterface, and skips it', function () {
        $problems = rejectedProblems(
            fn(DiscoveryProblems $problems) => new AcfLayoutDiscovery(new AcfLayoutRegistry(), $problems),
            InvalidAcfLayoutFixture::class,
        );

        expect($problems)->toBe([[
            'class' => InvalidAcfLayoutFixture::class,
            'attribute' => '#[AsAcfLayout]',
            'reason' =>
                InvalidAcfLayoutFixture::class
                    . ' has #[AsAcfLayout] but does not implement Studiometa\\Foehn\\Contracts\\AcfLayoutInterface, so the layout is not registered.',
            'fix' =>
                'Declare '
                    . InvalidAcfLayoutFixture::class
                    . ' with `implements \\Studiometa\\Foehn\\Contracts\\AcfLayoutInterface`.',
        ]]);
    });

    it('skips an #[AsAcfBlock] class without the interface, and leaves the report to AcfBlockDiscovery', function () {
        $problems = new DiscoveryProblems();
        $discovery = new AcfLayoutDiscovery(new AcfLayoutRegistry(), $problems);

        discoverFixture($discovery, InvalidAcfBlockFixture::class, $this->location);

        expect($discovery->getItems())->toHaveCount(0);
        expect($problems->all())->toBe([]);
    });

    it('fills the registry on apply', function () {
        discoverFixture($this->discovery, AcfLayoutFixture::class, $this->location);
        discoverFixture($this->discovery, AcfBlockFixture::class, $this->location);

        $this->discovery->apply();

        expect($this->registry->get('quote')['className'] ?? null)->toBe(AcfLayoutFixture::class);
        expect($this->registry->get('testimonial')['className'] ?? null)->toBe(AcfBlockFixture::class);
    });

    it('registers nothing with WordPress', function () {
        wp_stub_reset();
        discoverFixture($this->discovery, AcfLayoutFixture::class, $this->location);

        $this->discovery->apply();

        expect($GLOBALS['wp_stub_calls'])->toBe([]);
    });
});

describe('AcfLayoutDiscovery caching', function () {
    it('restores every item through a cache file, with the attributes as instances', function () {
        discoverFixture($this->discovery, AcfLayoutFixture::class, $this->location);
        discoverFixture($this->discovery, AcfBlockFixture::class, $this->location);

        $registry = new AcfLayoutRegistry();
        $restored = restoreThroughCacheFile(
            $this->discovery,
            new AcfLayoutDiscovery($registry, new DiscoveryProblems()),
        );

        expect(iterator_to_array($restored->getItems()))->toEqual(iterator_to_array($this->discovery->getItems()));

        $restored->apply();

        expect($registry->get('quote')['attribute'] ?? null)->toBeInstanceOf(AsAcfLayout::class);
        expect($registry->get('testimonial')['attribute'] ?? null)->toBeInstanceOf(AsAcfBlock::class);
    });
});
