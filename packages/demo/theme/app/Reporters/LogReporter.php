<?php

declare(strict_types=1);

namespace Demo\Reporters;

use Studiometa\Foehn\Contracts\ExceptionReporter;
use Throwable;

/**
 * Writes each reported exception to the PHP log, one line each, which `wp foehn log`
 * reads.
 *
 * The demo has no error tracker, so this is where its reported exceptions go: the ones
 * the theme gives to `Studiometa\Foehn\report()`, the ones WP-CLI catches around a
 * command, and the ones of its jobs and crons that Action Scheduler runs, with
 * `source: job` or `cron`, the class, the hook, the group and the action ID. A project with Sentry or OpenTelemetry writes its reporter the same way and
 * calls the SDK in `report()`. Discovery finds the class: there is no attribute and no
 * config key.
 */
final class LogReporter implements ExceptionReporter
{
    public function report(Throwable $e, array $context): void
    {
        error_log(sprintf(
            '[demo] Reported %s: %s in %s:%d %s',
            $e::class,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            json_encode($context, JSON_UNESCAPED_SLASHES),
        ));
    }
}
