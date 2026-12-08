<?php

declare(strict_types=1);

namespace App\Reporters;

use Studiometa\Foehn\Contracts\ExceptionReporter;
use Throwable;

/**
 * A reporter that `ReportingTest` copies into `theme/app/Reporters/` for its file.
 *
 * It keeps each exception it gets in an option, so the test can read what reached it.
 */
final class SmokeReporter implements ExceptionReporter
{
    public function report(Throwable $e, array $context): void
    {
        $reports = get_option('foehn_smoke_reports', []);
        $reports = is_array($reports) ? $reports : [];
        $reports[] = ['class' => $e::class, 'message' => $e->getMessage(), 'context' => $context];

        update_option('foehn_smoke_reports', $reports, false);
    }
}
