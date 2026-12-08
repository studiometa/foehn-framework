<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Jobs;

use RuntimeException;
use Studiometa\Foehn\Contracts\TracesJobs;
use Studiometa\Foehn\Errors\Reporting;
use Tempest\Container\Container;
use Tempest\Container\Singleton;
use Throwable;

/**
 * Runs the `#[AsJob]` handlers and the `#[AsCron]` classes when Action Scheduler fires
 * their hooks, and reports their exceptions.
 *
 * `JobDiscovery` and `CronDiscovery` register `runJob()` and `runCron()` with
 * `add_action()`: named methods, not closures, so an OpenTelemetry hook can watch a run
 * with no code.
 *
 * ## Reported once, then rethrown
 *
 * Action Scheduler catches each `Throwable` of an action, wraps it in a new `Exception`,
 * marks the action failed and logs the message. No global handler sees the exception.
 * So the runner gives the original exception to `Reporting`, with the context of the
 * run, and throws it again: Action Scheduler still marks the action failed. `Reporting`
 * reports an exception object once, so a job that WP-CLI then sees is not reported a
 * second time.
 *
 * Action Scheduler does not retry a failed action, so the context has no attempt.
 *
 * ## Traced
 *
 * Each discovered reporter that implements TracesJobs wraps the run: a Sentry
 * transaction and cron check-ins, an OpenTelemetry span. The exception is reported
 * inside these traces. With no such reporter, the run is not traced.
 */
#[Singleton]
final class JobRunner
{
    /** The ID of the action that Action Scheduler runs now, or null outside an action. */
    private ?int $actionId = null;

    private bool $listens = false;

    public function __construct(
        private readonly JobRegistry $registry,
        private readonly Container $container,
    ) {}

    /**
     * Follow the actions that Action Scheduler runs, for the `action_id` of a report.
     * Calling it again does nothing.
     */
    public function listen(): void
    {
        if ($this->listens) {
            return;
        }

        $this->listens = true;

        add_action('action_scheduler_begin_execute', [$this, 'beginAction']);
        add_action('action_scheduler_after_execute', [$this, 'endAction']);
        add_action('action_scheduler_failed_execution', [$this, 'endAction']);
    }

    /**
     * Keep the ID of the action that Action Scheduler starts, for the context of a report.
     *
     * Hooked to `action_scheduler_begin_execute`.
     */
    public function beginAction(int|string $actionId): void
    {
        $this->actionId = (int) $actionId;
    }

    /**
     * Forget the ID of the action that Action Scheduler ended.
     *
     * Hooked to `action_scheduler_after_execute` and `action_scheduler_failed_execution`,
     * so an action of another plugin does not leave its ID behind.
     */
    public function endAction(): void
    {
        $this->actionId = null;
    }

    /**
     * Run the `#[AsJob]` handler of a job, with the job that the payload holds.
     *
     * Hooked to the hook of each job. The class of the job in the payload gives the handler.
     *
     * @param array<string, mixed> $payload What `JobSerializer::serialize()` made
     * @throws Throwable The exception of the handler, after it is reported
     */
    public function runJob(array $payload): void
    {
        $jobClass = is_string($payload['__class'] ?? null) ? $payload['__class'] : '';
        $job = $this->registry->getForDto($jobClass);

        $this->run(
            new JobRun(
                source: 'job',
                className: $job['handlerClass'] ?? $jobClass,
                hook: $job['hook'] ?? (string) current_action(),
                group: $job['group'] ?? null,
                actionId: $this->actionId,
            ),
            function () use ($job, $jobClass, $payload): void {
                if ($job === null) {
                    throw new RuntimeException(sprintf('No #[AsJob] class handles the job %s.', $jobClass));
                }

                /** @var callable $handler */
                $handler = $this->container->get($job['handlerClass']);
                $handler(JobSerializer::deserialize($payload));
            },
            [
                'source' => 'job',
                'job.class' => $job['handlerClass'] ?? null,
                'job.hook' => $job['hook'] ?? null,
                'job.group' => $job['group'] ?? null,
            ],
        );
    }

    /**
     * Run each `#[AsCron]` class of the current hook, in the order of their registration.
     *
     * Hooked to the hook of each cron. Action Scheduler gives a cron no argument, so the
     * hook that runs gives the classes. The exception of a class stops the classes after it.
     *
     * @throws Throwable The exception of a class, after it is reported
     */
    public function runCron(): void
    {
        $hook = (string) current_action();
        $crons = $this->registry->getCrons($hook);

        if ($crons === []) {
            $this->run(
                new JobRun(source: 'cron', className: $hook, hook: $hook, actionId: $this->actionId),
                static fn() => throw new RuntimeException(sprintf('No #[AsCron] class runs on the hook %s.', $hook)),
                ['source' => 'cron', 'job.class' => null, 'job.hook' => $hook, 'job.group' => null],
            );
        }

        foreach ($crons as $cron) {
            $this->run(
                new JobRun(
                    source: 'cron',
                    className: $cron['className'],
                    hook: $hook,
                    group: $cron['group'],
                    actionId: $this->actionId,
                    monitor: $cron['monitor'],
                ),
                function () use ($cron): void {
                    /** @var callable $instance */
                    $instance = $this->container->get($cron['className']);
                    $instance();
                },
                [
                    'source' => 'cron',
                    'job.class' => $cron['className'],
                    'job.hook' => $hook,
                    'job.group' => $cron['group'],
                ],
            );
        }
    }

    /**
     * Run the work inside the trace of each tracer. Report its exception with the context
     * and the action ID, inside the traces, and throw it again.
     *
     * @param callable(): void $work
     * @param array<string, scalar|null> $context
     * @throws Throwable
     */
    private function run(JobRun $run, callable $work, array $context): void
    {
        $next = function () use ($run, $work, $context): void {
            try {
                $work();
            } catch (Throwable $e) {
                $this->report($e, [...$context, 'action_id' => $run->actionId]);

                throw $e;
            }
        };

        // The first tracer is the outermost.
        foreach (array_reverse($this->tracers()) as $tracer) {
            $inner = $next;
            $next = fn() => $this->traceWith($tracer, $run, $inner);
        }

        $next();
    }

    /**
     * Run the work inside the trace of one tracer.
     *
     * A tracer that fails does not change the run: the work runs once, and its exception
     * is the one thrown. A tracer that throws before it calls the work, or that never
     * calls it, gets the work run without a trace. A tracer that drops the exception of
     * the work gets it thrown again.
     *
     * @param callable(): void $work
     * @throws Throwable The exception of the work
     */
    private function traceWith(TracesJobs $tracer, JobRun $run, callable $work): void
    {
        $called = false;
        $error = null;

        try {
            $tracer->trace($run, static function () use ($work, &$called, &$error): void {
                $called = true;

                try {
                    $work();
                } catch (Throwable $e) {
                    $error = $e;

                    throw $e;
                }
            });
        } catch (Throwable $e) {
            if ($e === $error) {
                throw $e;
            }

            // The tracer failed: the run goes on below as if it had not.
        }

        if (!$called) {
            $work();

            return;
        }

        if ($error !== null) {
            throw $error;
        }
    }

    /**
     * The discovered reporters that trace runs. None when `Reporting` cannot be built.
     *
     * `Reporting` comes from the container when a job runs, not in the constructor:
     * injecting it would put `DiscoveryRunner` in the construction of its own discoveries.
     *
     * @return list<TracesJobs>
     */
    private function tracers(): array
    {
        try {
            return $this->container->get(Reporting::class)->tracers();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Give the exception to `Reporting`. Never throws, so the exception of the work is
     * the one that Action Scheduler gets.
     *
     * @param array<string, scalar|null> $context
     */
    private function report(Throwable $e, array $context): void
    {
        try {
            $this->container->get(Reporting::class)->report($e, $context);
        } catch (Throwable) {
            return;
        }
    }
}
