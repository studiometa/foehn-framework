<?php

declare(strict_types=1);

namespace Tests\Fixtures\Reporters;

use RuntimeException;
use Studiometa\Foehn\Contracts\ExceptionReporter;
use Throwable;

/**
 * A reporter that keeps what it gets, and then throws.
 */
final class ThrowingReporter implements ExceptionReporter
{
    public function report(Throwable $e, array $context): void
    {
        ReportLog::add(self::class, $e->getMessage(), $context);

        throw new RuntimeException('The reporter failed.');
    }
}
