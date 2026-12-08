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
 * `source: job` or `cron`, the class, the hook, the group and the action ID. Discovery
 * finds the class: there is no attribute and no config key.
 *
 * A project with Sentry or OpenTelemetry extends `SentryReporter` or
 * `OpenTelemetryReporter` with a class of one line instead. The demo does not: it has
 * no DSN and no collector, and the `error-reporting` check of the production profile
 * fails a Sentry or OpenTelemetry reporter whose backend is not configured.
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
