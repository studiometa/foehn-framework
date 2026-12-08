<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Contracts;

/**
 * An exception that gives its own context to the reporters.
 *
 * `Errors\Reporting` merges this context into the context it gives to each
 * ExceptionReporter. On a key that both have, the context of the caller of
 * `Studiometa\Foehn\report()` wins.
 */
interface ProvidesContext
{
    /**
     * @return array<string, scalar|null>
     */
    public function context(): array;
}
