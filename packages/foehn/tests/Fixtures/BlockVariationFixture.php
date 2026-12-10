<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Studiometa\Foehn\Attributes\AsBlockVariation;

#[AsBlockVariation(
    block: 'core/group',
    name: 'card',
    title: 'Card',
    description: 'A group with a heading and a paragraph.',
    icon: 'id',
    category: 'design',
    keywords: ['card', 'box'],
    attributes: ['className' => 'card'],
    innerBlocks: [['core/heading', ['level' => 3]], ['core/paragraph']],
    scope: ['inserter', 'transform'],
    isActive: ['className'],
    isDefault: true,
)]
#[AsBlockVariation(block: 'core/quote', name: 'testimonial', title: 'Testimonial')]
final class BlockVariationFixture {}
