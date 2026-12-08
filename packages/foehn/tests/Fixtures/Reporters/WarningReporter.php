<?php

declare(strict_types=1);

namespace Tests\Fixtures\Reporters;

use Studiometa\Foehn\Contracts\ExceptionReporter;
use Throwable;

/**
 * A reporter that raises a warning, and then keeps what it gets.
 */
final class WarningReporter implements ExceptionReporter
{
    public function report(Throwable $e, array $context): void
    {
        trigger_error('The reporter warns.', E_USER_WARNING);

        ReportLog::add(self::class, $e->getMessage(), $context);
    }
}
