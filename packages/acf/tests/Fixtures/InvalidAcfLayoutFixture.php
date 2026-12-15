<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Studiometa\Foehn\Attributes\AsAcfLayout;

/**
 * Invalid: has #[AsAcfLayout] but does NOT implement AcfLayoutInterface.
 */
#[AsAcfLayout(name: 'invalid', title: 'Invalid')]
final class InvalidAcfLayoutFixture {}
