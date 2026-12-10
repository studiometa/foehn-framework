<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Studiometa\Foehn\Attributes\AsBlockStyle;

#[AsBlockStyle(block: 'core/image', name: 'polaroid', label: 'Polaroid')]
#[AsBlockStyle(
    block: ['core/quote', 'core/pullquote'],
    name: 'serif',
    label: 'Serif',
    isDefault: true,
    inlineStyle: '.is-style-serif { font-family: serif; }',
    styleHandle: 'acme-serif',
    styleData: ['typography' => ['fontFamily' => 'serif']],
)]
final class BlockStyleFixture {}
