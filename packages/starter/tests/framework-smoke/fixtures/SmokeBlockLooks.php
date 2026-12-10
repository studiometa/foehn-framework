<?php

declare(strict_types=1);

namespace App\Blocks;

use Studiometa\Foehn\Attributes\AsBlockStyle;
use Studiometa\Foehn\Attributes\AsBlockVariation;

/**
 * A block style and a block variation of core blocks, copied into the starter by
 * `BlockStylesAndVariationsTest`.
 */
#[AsBlockStyle(
    block: ['core/image', 'core/gallery'],
    name: 'smoke-framed',
    label: 'Smoke framed',
    inlineStyle: '.is-style-smoke-framed { outline: 1px solid; }',
)]
#[AsBlockVariation(
    block: 'core/group',
    name: 'smoke-card',
    title: 'Smoke card',
    attributes: ['className' => 'smoke-card'],
    innerBlocks: [['core/paragraph']],
    isActive: ['className'],
)]
final class SmokeBlockLooks {}
