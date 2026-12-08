<?php

declare(strict_types=1);

use OpenTelemetry\API\Logs\Severity;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\SDK\Logs\Exporter\InMemoryExporter as InMemoryLogExporter;
use OpenTelemetry\SDK\Logs\LoggerProvider;
use OpenTelemetry\SDK\Logs\Processor\SimpleLogRecordProcessor;
use OpenTelemetry\SDK\Logs\ReadableLogRecord;
use OpenTelemetry\SDK\Sdk;
use OpenTelemetry\SDK\Trace\ImmutableSpan;
use OpenTelemetry\SDK\Trace\SpanExporter\InMemoryExporter as InMemorySpanExporter;
use OpenTelemetry\SDK\Trace\SpanProcessor\SimpleSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProvider;
use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Contracts\ExceptionReporter;
use Studiometa\Foehn\Integrations\OpenTelemetry\OpenTelemetryReporter;
use Studiometa\Foehn\Jobs\JobRun;
use Tests\Fixtures\Integrations\OpenTelemetry\OpenTelemetry;
use Tests\Fixtures\Integrations\OpenTelemetry\OpenTelemetryWithoutApi;

/**
 * Report the exception inside a span of an SDK that exports in memory, as the
 * OpenTelemetry SDK autoloader would set it up, and return what it exported.
 *
 * @param array<string, scalar|null> $context
 * @return array{span: ImmutableSpan, logs: list<ReadableLogRecord>}
 */
function reportInSpan(ExceptionReporter $reporter, Throwable $e, array $context): array
{
    $spans = new InMemorySpanExporter();
    $logs = new InMemoryLogExporter();
    $tracerProvider = new TracerProvider(new SimpleSpanProcessor($spans));
    $loggerProvider = LoggerProvider::builder()->addLogRecordProcessor(new SimpleLogRecordProcessor($logs))->build();

    $sdk = Sdk::builder()
        ->setTracerProvider($tracerProvider)
        ->setLoggerProvider($loggerProvider)
        ->buildAndRegisterGlobal();

    try {
        $span = $tracerProvider->getTracer('test')->spanBuilder('request')->startSpan();
        $active = $span->activate();

        try {
            $reporter->report($e, $context);
        } finally {
            $active->detach();
            $span->end();
        }
    } finally {
        $sdk->detach();
    }

    /** @var list<ImmutableSpan> $exported */
    $exported = $spans->getSpans();

    return ['span' => $exported[0], 'logs' => array_values($logs->getStorage()->getArrayCopy())];
}

describe('OpenTelemetryReporter', function () {
    it('records the exception on the current span, with the context as attributes', function () {
        $result = reportInSpan(new OpenTelemetry(new FoehnConfig()), new RuntimeException('Payment failed'), [
            'source' => 'report',
            'order' => 7,
            'note' => null,
        ]);

        $events = $result['span']->getEvents();

        expect($events)->toHaveCount(1);
        expect($events[0]->getName())->toBe('exception');
        expect($events[0]->getAttributes()->get('exception.message'))->toBe('Payment failed');
        expect($events[0]->getAttributes()->get('foehn.source'))->toBe('report');
        expect($events[0]->getAttributes()->get('foehn.order'))->toBe(7);
        expect($events[0]->getAttributes()->has('foehn.note'))->toBeFalse();
    });

    it('leaves the status of the span unset for a handled exception', function () {
        $result = reportInSpan(new OpenTelemetry(new FoehnConfig()), new RuntimeException('Payment failed'), [
            'source' => 'report',
        ]);

        expect($result['span']->getStatus()->getCode())->toBe(StatusCode::STATUS_UNSET);
    });

    it('sets the status of the span to error for an exception of a job', function () {
        $result = reportInSpan(new OpenTelemetry(new FoehnConfig()), new RuntimeException('Import failed'), [
            'source' => 'job',
            'job.class' => 'App\Jobs\ImportProducts',
        ]);

        expect($result['span']->getStatus()->getCode())->toBe(StatusCode::STATUS_ERROR);
        expect($result['span']->getStatus()->getDescription())->toBe('Import failed');
        expect($result['span']->getEvents()[0]->getAttributes()->get('foehn.job.class'))
            ->toBe('App\Jobs\ImportProducts');
    });

    it('emits one log record with the exception attributes, on the current span', function () {
        $result = reportInSpan(new OpenTelemetry(new FoehnConfig()), new RuntimeException('Payment failed'), [
            'source' => 'report',
        ]);

        expect($result['logs'])->toHaveCount(1);

        $log = $result['logs'][0];
        $attributes = $log->getAttributes();

        expect($log->getBody())->toBe('Payment failed');
        expect($log->getSeverityNumber())->toBe(Severity::ERROR->value);
        expect($log->getInstrumentationScope()->getName())->toBe('studiometa/foehn');
        expect($log->getSpanContext()?->getSpanId())->toBe($result['span']->getSpanId());
        expect($attributes->get('exception.type'))->toBe(RuntimeException::class);
        expect($attributes->get('exception.message'))->toBe('Payment failed');
        expect($attributes->get('exception.stacktrace'))->toContain('RuntimeException: Payment failed');
        expect($attributes->get('foehn.source'))->toBe('report');
    });

    it('does nothing without the SDK: the API has no span and no logger', function () {
        expect(fn() => new OpenTelemetry(new FoehnConfig())->report(new RuntimeException('Payment failed'), [
            'source' => 'job',
        ]))->not->toThrow(Throwable::class);
    });

    it('does nothing without the API, and gives a notice in debug mode only', function () {
        $result = reportInSpan(new OpenTelemetryWithoutApi(new FoehnConfig()), new RuntimeException('Payment failed'), [
            'source' => 'job',
        ]);

        $notices = [];
        set_error_handler(function (int $errno, string $errstr) use (&$notices): bool {
            $notices[] = $errstr;

            return true;
        }, E_USER_NOTICE);

        try {
            new OpenTelemetryWithoutApi(new FoehnConfig(debug: true));
            new OpenTelemetry(new FoehnConfig(debug: true));
        } finally {
            restore_error_handler();
        }

        expect($result['span']->getEvents())->toBe([]);
        expect($result['logs'])->toBe([]);
        expect($notices)->toBe([
            '[Foehn] ' . OpenTelemetryWithoutApi::class . ' reports nothing: open-telemetry/api is not installed.',
        ]);
    });
});

/**
 * Trace a run with an SDK that exports in memory, and return the exported spans. The
 * work reports its exception through the reporter, as `JobRunner` does inside the traces.
 *
 * @return list<ImmutableSpan>
 */
function traceRun(OpenTelemetryReporter $reporter, JobRun $run, ?Throwable $exception = null): array
{
    $spans = new InMemorySpanExporter();
    $sdk = Sdk::builder()
        ->setTracerProvider(new TracerProvider(new SimpleSpanProcessor($spans)))
        ->setLoggerProvider(LoggerProvider::builder()->build())
        ->buildAndRegisterGlobal();

    try {
        $reporter->trace($run, static function () use ($reporter, $run, $exception): void {
            if ($exception === null) {
                return;
            }

            $reporter->report($exception, ['source' => $run->source]);

            throw $exception;
        });
    } catch (Throwable $e) {
        if ($e !== $exception) {
            throw $e;
        }
    } finally {
        $sdk->detach();
    }

    /** @var list<ImmutableSpan> $exported */
    $exported = $spans->getSpans();

    return $exported;
}

describe('OpenTelemetryReporter traces', function () {
    it('makes a consumer span for each run, with the messaging attributes', function () {
        $spans = traceRun(
            new OpenTelemetry(new FoehnConfig()),
            new JobRun('job', 'App\Jobs\ImportProductsHandler', 'foehn/app/jobs/import_products', 'imports', 17),
        );

        expect($spans)->toHaveCount(1);
        expect($spans[0]->getName())->toBe('process foehn/app/jobs/import_products');
        expect($spans[0]->getKind())->toBe(SpanKind::KIND_CONSUMER);
        expect($spans[0]->getInstrumentationScope()->getName())->toBe('studiometa/foehn');
        expect($spans[0]->getStatus()->getCode())->toBe(StatusCode::STATUS_UNSET);
        expect($spans[0]->getAttributes()->toArray())->toBe([
            'messaging.system' => 'action_scheduler',
            'messaging.operation.type' => 'process',
            'messaging.destination.name' => 'imports',
            'messaging.message.id' => '17',
            'foehn.source' => 'job',
            'foehn.job.class' => 'App\Jobs\ImportProductsHandler',
            'foehn.job.hook' => 'foehn/app/jobs/import_products',
        ]);
    });

    it('records the exception of a failed run on its span, with error.type and an error status', function () {
        $spans = traceRun(
            new OpenTelemetry(new FoehnConfig()),
            new JobRun('cron', 'App\Jobs\Cleanup', 'foehn/app/jobs/cleanup'),
            new LogicException('Cleanup failed'),
        );

        expect($spans)->toHaveCount(1);
        expect($spans[0]->getAttributes()->get('error.type'))->toBe(LogicException::class);
        expect($spans[0]->getAttributes()->has('messaging.destination.name'))->toBeFalse();
        expect($spans[0]->getStatus()->getCode())->toBe(StatusCode::STATUS_ERROR);
        expect($spans[0]->getStatus()->getDescription())->toBe('Cleanup failed');
        expect($spans[0]->getEvents()[0]->getAttributes()->get('exception.message'))->toBe('Cleanup failed');
    });

    it('throws the exception of the run again', function () {
        $exception = new RuntimeException('Import failed');

        expect(fn() => new OpenTelemetry(new FoehnConfig())->trace(
            new JobRun('job', 'App\Jobs\ImportProductsHandler', 'foehn/app/jobs/import_products'),
            static fn() => throw $exception,
        ))
            ->toThrow($exception);
    });

    it('runs the work with no span without the API', function () {
        $ran = false;
        $spans = traceRun(
            new OpenTelemetryWithoutApi(new FoehnConfig()),
            new JobRun('cron', 'App\Jobs\Cleanup', 'foehn/app/jobs/cleanup'),
        );

        new OpenTelemetryWithoutApi(new FoehnConfig())->trace(
            new JobRun('cron', 'App\Jobs\Cleanup', 'foehn/app/jobs/cleanup'),
            static function () use (&$ran): void {
                $ran = true;
            },
        );

        expect($spans)->toBe([]);
        expect($ran)->toBeTrue();
    });
});
