<?php

declare(strict_types=1);

namespace Tests\Fixtures\Reporters;

use Studiometa\Foehn\Contracts\ExceptionReporter;
use Throwable;

/**
 * Abstract, as the adapters Føhn ships, so discovery skips it.
 */
abstract class BaseReporter implements ExceptionReporter
{
    public function report(Throwable $e, array $context): void
    {
        ReportLog::add(static::class, $e->getMessage(), $context);
    }
}
