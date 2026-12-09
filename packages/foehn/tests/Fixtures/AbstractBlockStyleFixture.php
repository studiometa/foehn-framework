<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Studiometa\Foehn\Attributes\AsBlockStyle;
use Studiometa\Foehn\Attributes\AsBlockVariation;

#[AsBlockStyle(block: 'core/image', name: 'abstract-style', label: 'Abstract style')]
#[AsBlockVariation(block: 'core/group', name: 'abstract-variation', title: 'Abstract variation')]
abstract class AbstractBlockStyleFixture {}
