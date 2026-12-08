<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Integrations\OpenTelemetry;

use OpenTelemetry\API\Globals;
use OpenTelemetry\API\Logs\LogRecord;
use OpenTelemetry\API\Logs\Severity;
use OpenTelemetry\API\Trace\Span;
use OpenTelemetry\API\Trace\StatusCode;
use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Contracts\ExceptionReporter;
use Throwable;

/**
 * Records the reported exceptions on the current OpenTelemetry span, and emits one
 * log record for each.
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
 */
abstract class OpenTelemetryReporter implements ExceptionReporter
{
    /**
     * The name of the instrumentation scope of the log records.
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

    /**
     * Whether the OpenTelemetry API is installed.
     */
    protected static function apiLoaded(): bool
    {
        return class_exists(Globals::class);
    }
}
