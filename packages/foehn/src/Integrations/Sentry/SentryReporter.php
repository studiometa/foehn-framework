<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Integrations\Sentry;

use Sentry\EventHint;
use Sentry\ExceptionMechanism;
use Sentry\MonitorConfig;
use Sentry\MonitorSchedule;
use Sentry\MonitorScheduleUnit;
use Sentry\SentrySdk;
use Sentry\State\Scope;
use Sentry\Tracing\SpanContext;
use Sentry\Tracing\SpanStatus;
use Sentry\Tracing\TransactionContext;
use Sentry\Tracing\TransactionSource;
use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Contracts\ExceptionReporter;
use Studiometa\Foehn\Contracts\TracesJobs;
use Studiometa\Foehn\Jobs\CronMonitor;
use Studiometa\Foehn\Jobs\JobRun;
use Throwable;

use function Sentry\withMonitor;

/**
 * Sends the reported exceptions to Sentry, and traces the runs of jobs and crons,
 * through the SDK that is already started.
 *
 * A project turns it on with a class of one line in its app directory:
 *
 * ```php
 * final class Sentry extends SentryReporter {}
 * ```
 *
 * It is abstract because Føhn scans its own package too: a concrete class here would
 * turn on in every project.
 *
 * It does not start the SDK and does not read a DSN: wp-sentry or `\Sentry\init()` in
 * `wp-config.php` does that. Without `sentry/sentry`, or before the SDK has a client,
 * it does nothing. The event has the context in a `foehn` context, the tags
 * `foehn.source` and `job.class`, and a mechanism that is handled for `report()` and
 * unhandled for the other sources (`wp-cli`, `job`, `cron`).
 *
 * Each run of a job or a cron is a transaction (op `queue.process` or `cron.run`, named
 * after the handler class), or a child span when a transaction already runs. A cron with
 * `#[AsCron(monitor: ...)]` also sends cron check-ins: in progress, then ok or error.
 */
abstract class SentryReporter implements ExceptionReporter, TracesJobs
{
    public function __construct(FoehnConfig $config)
    {
        if (!static::sdkLoaded() && $config->isDebugEnabled()) {
            trigger_error(
                sprintf('[Foehn] %s reports nothing: sentry/sentry is not installed.', static::class),
                E_USER_NOTICE,
            );
        }
    }

    public function report(Throwable $e, array $context): void
    {
        if (!static::sdkLoaded()) {
            return;
        }

        $hub = SentrySdk::getCurrentHub();

        if ($hub->getClient() === null) {
            return;
        }

        $source = (string) ($context['source'] ?? 'report');

        $hub->withScope(static function (Scope $scope) use ($hub, $e, $context, $source): void {
            $scope->setContext('foehn', $context);
            $scope->setTag('foehn.source', $source);

            if (($context['job.class'] ?? null) !== null) {
                $scope->setTag('job.class', (string) $context['job.class']);
            }

            $hub->captureException($e, EventHint::fromArray([
                'exception' => $e,
                'mechanism' => new ExceptionMechanism(ExceptionMechanism::TYPE_GENERIC, $source === 'report', [
                    'code' => $e->getCode(),
                ]),
            ]));
        });
    }

    public function trace(JobRun $run, callable $work): void
    {
        if (!static::sdkLoaded() || SentrySdk::getCurrentHub()->getClient() === null) {
            $work();

            return;
        }

        if ($run->monitor === null) {
            self::traceRun($run, $work);

            return;
        }

        withMonitor(
            $run->monitor->slug,
            static fn() => self::traceRun($run, $work),
            new MonitorConfig(self::schedule($run->monitor), timezone: self::timezone()),
        );
    }

    /**
     * Whether the Sentry SDK is installed.
     */
    protected static function sdkLoaded(): bool
    {
        return class_exists(SentrySdk::class);
    }

    /**
     * Run the work in a transaction, or in a child span of the span that runs.
     *
     * @param callable(): void $work
     */
    private static function traceRun(JobRun $run, callable $work): void
    {
        $hub = SentrySdk::getCurrentHub();
        $parent = $hub->getSpan();

        $span = $parent === null
            ? $hub->startTransaction(self::describe(
                TransactionContext::make()->setName($run->className)->setSource(TransactionSource::task()),
                $run,
            ))
            : $parent->startChild(self::describe(SpanContext::make()->setDescription($run->className), $run));

        $hub->setSpan($span);

        try {
            $work();
            $span->setStatus(SpanStatus::ok());
        } catch (Throwable $e) {
            $span->setStatus(SpanStatus::internalError());

            throw $e;
        } finally {
            $span->finish();
            $hub->setSpan($parent);
        }
    }

    /**
     * Give the span of a run its op, its data and its tags.
     *
     * @template T of SpanContext
     *
     * @param T $context
     * @return T
     */
    private static function describe(SpanContext $context, JobRun $run): SpanContext
    {
        $context->setOp($run->source === 'cron' ? 'cron.run' : 'queue.process');
        $context->setData(array_filter(
            [
                'messaging.system' => 'action_scheduler',
                'messaging.destination.name' => $run->group,
                'messaging.message.id' => $run->actionId === null ? null : (string) $run->actionId,
                'job.hook' => $run->hook,
            ],
            static fn(?string $value): bool => $value !== null,
        ));
        $context->setTags(['foehn.source' => $run->source, 'job.class' => $run->className]);

        return $context;
    }

    /**
     * The schedule of the monitor: the cron expression, or the interval in whole minutes.
     */
    private static function schedule(CronMonitor $monitor): MonitorSchedule
    {
        if ($monitor->expression !== null) {
            return MonitorSchedule::crontab($monitor->expression);
        }

        return MonitorSchedule::interval(
            (int) ceil((int) $monitor->intervalSeconds / 60),
            MonitorScheduleUnit::minute(),
        );
    }

    /**
     * The timezone of the site, in which `SiteTimezoneCronSchedule` reads a cron
     * expression, as a name that Sentry accepts.
     *
     * A site set to a UTC offset has no zone name: a whole number of hours becomes its
     * `Etc/GMT` zone (`+02:00` gives `Etc/GMT-2`). Another offset gives null, and Sentry
     * reads the expression in UTC.
     */
    private static function timezone(): ?string
    {
        $name = wp_timezone()->getName();
        $matches = [];

        if (preg_match('/^([+-])(\d{2}):(\d{2})$/', $name, $matches) !== 1) {
            return $name;
        }

        if ($matches[3] !== '00') {
            return null;
        }

        $hours = (int) $matches[2];

        if ($hours === 0) {
            return 'UTC';
        }

        // The sign of an Etc/GMT zone is the opposite of the sign of its offset.
        return sprintf('Etc/GMT%s%d', $matches[1] === '+' ? '-' : '+', $hours);
    }
}
