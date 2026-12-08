<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Integrations\OpenTelemetry;

use OpenTelemetry\API\Globals;
use OpenTelemetry\API\Logs\LogRecord;
use OpenTelemetry\API\Logs\Severity;
use OpenTelemetry\API\Trace\Span;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Contracts\ExceptionReporter;
use Studiometa\Foehn\Contracts\TracesJobs;
use Studiometa\Foehn\Jobs\JobRun;
use Throwable;

/**
 * Records the reported exceptions on the current OpenTelemetry span, and emits one
 * log record for each. Traces each run of a job or a cron as a span.
 *
 * A project turns it on with a class of one line in its app directory:
 *
 * ```php
 * final class OpenTelemetry extends OpenTelemetryReporter {}
 * ```
 *
 * It is abstract because Føhn scans its own package too: a concrete class here would
 * turn on in every project.
 *
 * It does not start the SDK: the OpenTelemetry SDK autoloader does that. Without
 * `open-telemetry/api` it does nothing, and without the SDK the API does nothing.
 * Each key of the context becomes an attribute `foehn.<key>`. An exception of another
 * source than `report()` (`wp-cli`, `job`, `cron`) also sets the status of the span to
 * error. The log record has the `exception.*` attributes, and the current span.
 *
 * The span of a run is a `CONSUMER` span named `process {hook}`, with the messaging
 * attributes of Action Scheduler. The exception of the run is recorded on it.
 */
abstract class OpenTelemetryReporter implements ExceptionReporter, TracesJobs
{
    /**
     * The name of the instrumentation scope of the log records and the spans.
     */
    public const string SCOPE = 'studiometa/foehn';

    public function __construct(FoehnConfig $config)
    {
        if (!static::apiLoaded() && $config->isDebugEnabled()) {
            trigger_error(
                sprintf('[Foehn] %s reports nothing: open-telemetry/api is not installed.', static::class),
                E_USER_NOTICE,
            );
        }
    }

    public function report(Throwable $e, array $context): void
    {
        if (!static::apiLoaded()) {
            return;
        }

        $attributes = [];

        foreach ($context as $key => $value) {
            if ($value === null) {
                continue;
            }

            $attributes['foehn.' . $key] = $value;
        }

        $span = Span::getCurrent();
        $span->recordException($e, $attributes);

        if (($context['source'] ?? 'report') !== 'report') {
            $span->setStatus(StatusCode::STATUS_ERROR, $e->getMessage());
        }

        Globals::loggerProvider()
            ->getLogger(self::SCOPE)
            ->emit(new LogRecord($e->getMessage())
                ->setSeverityNumber(Severity::ERROR)
                ->setSeverityText('ERROR')
                ->setAttributes([
                    ...$attributes,
                    'exception.type' => $e::class,
                    'exception.message' => $e->getMessage(),
                    'exception.stacktrace' => (string) $e,
                ]));
    }

    public function trace(JobRun $run, callable $work): void
    {
        if (!static::apiLoaded()) {
            $work();

            return;
        }

        $attributes = array_filter(
            [
                'messaging.system' => 'action_scheduler',
                'messaging.operation.type' => 'process',
                'messaging.destination.name' => $run->group,
                'messaging.message.id' => $run->actionId === null ? null : (string) $run->actionId,
                'foehn.source' => $run->source,
                'foehn.job.class' => $run->className,
                'foehn.job.hook' => $run->hook,
            ],
            static fn(?string $value): bool => $value !== null,
        );

        $span = Globals::tracerProvider()
            ->getTracer(self::SCOPE)
            ->spanBuilder('process ' . $run->hook)
            ->setSpanKind(SpanKind::KIND_CONSUMER)
            ->setAttributes($attributes)
            ->startSpan();
        $scope = $span->activate();

        try {
            $work();
        } catch (Throwable $e) {
            $span->setAttribute('error.type', $e::class);
            $span->setStatus(StatusCode::STATUS_ERROR, $e->getMessage());

            throw $e;
        } finally {
            $scope->detach();
            $span->end();
        }
    }

    /**
     * Whether the OpenTelemetry API is installed.
     */
    protected static function apiLoaded(): bool
    {
        return class_exists(Globals::class);
    }
}
