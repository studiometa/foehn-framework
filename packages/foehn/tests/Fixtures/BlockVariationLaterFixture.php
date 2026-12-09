<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Studiometa\Foehn\Attributes\AsBlockVariation;

/**
 * A second class with a variation of `core/group`. Its name sorts after
 * BlockVariationFixture, so its variation comes after the card.
 */
#[AsBlockVariation(block: 'core/group', name: 'banner', title: 'Banner')]
final class BlockVariationLaterFixture {}
