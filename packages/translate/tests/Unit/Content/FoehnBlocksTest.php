<?php

declare(strict_types=1);

use Studiometa\Foehn\Discovery\BlockDiscovery;
use Studiometa\Foehn\Discovery\DiscoveryProblems;
use Studiometa\Foehn\Translate\Content\FoehnBlocks;
use Studiometa\Foehn\Translate\Tests\Support\HeroBlock;
use Tempest\Reflection\ClassReflector;

describe('FoehnBlocks', function () {
    it('gives the translatable attributes of a Føhn block, with their format', function () {
        $discovery = new BlockDiscovery(new DiscoveryProblems());
        $discovery->discover(testDiscoveryLocation('Studiometa\\Foehn\\Translate\\Tests\\', __DIR__), new ClassReflector(HeroBlock::class));
        $blocks = new FoehnBlocks(translateDiscoveryRunner([BlockDiscovery::class => $discovery]));

        expect($blocks->translatable('test/hero'))->toBe(['heading' => 'text', 'body' => 'html']);
        // Read once, then kept.
        expect($blocks->translatable('test/hero'))->toBe(['heading' => 'text', 'body' => 'html']);
    });

    it('gives nothing for a block that is not a Føhn block', function () {
        $discovery = new BlockDiscovery(new DiscoveryProblems());
        $discovery->discover(testDiscoveryLocation('Studiometa\\Foehn\\Translate\\Tests\\', __DIR__), new ClassReflector(HeroBlock::class));
        $blocks = new FoehnBlocks(translateDiscoveryRunner([BlockDiscovery::class => $discovery]));

        expect($blocks->translatable('core/paragraph'))->toBe([]);
    });

    it('gives nothing when discovery found no block', function () {
        expect(new FoehnBlocks(translateDiscoveryRunner())->translatable('test/hero'))->toBe([]);
    });
});
