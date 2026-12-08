<?php

declare(strict_types=1);

namespace Tests\Fixtures\Reporters;

use RuntimeException;
use Studiometa\Foehn\Contracts\ProvidesContext;

/**
 * An exception that gives its own context.
 */
final class OrderFailed extends RuntimeException implements ProvidesContext
{
    public function context(): array
    {
        return ['order' => 42, 'gateway' => 'stripe'];
    }
}
