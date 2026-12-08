<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Errors;

use Studiometa\Foehn\Contracts\ExceptionReporter;
use Studiometa\Foehn\Contracts\ProvidesContext;
use Studiometa\Foehn\Contracts\TracesJobs;
use Studiometa\Foehn\Discovery\DiscoveryRunner;
use Studiometa\Foehn\Discovery\ExceptionReporterDiscovery;
use Tempest\Container\Container;
use Tempest\Container\Singleton;
use Throwable;
use WeakMap;

/**
 * Gives an exception that code caught to each discovered ExceptionReporter, and to the
 * error recorder when it runs.
 *
 * It gets the exceptions of `Studiometa\Foehn\report()`, the exceptions that WP-CLI
 * catches around a command (see `WpCliLogger`) and the exceptions of jobs and crons (see
 * `Jobs\JobRunner`). It never gets an uncaught exception, a
 * fatal error or a PHP warning: an error tracker gets those through its own handlers,
 * which `ErrorRecorder` keeps in the chain.
 *
 * ## It never breaks the code that reports
 *
 * Each reporter runs in a `try`, with its warnings silenced, as `ErrorRecorder::write()`
 * does. A reporter that throws or warns is skipped, and the next one runs.
 *
 * ## Once per exception
 *
 * It reports each exception object once per request: `report($e)` followed by
 * `throw $e`, or a job exception that WP-CLI then sees, reaches each reporter once.
 */
#[Singleton]
final class Reporting
{
    /** @var list<ExceptionReporter>|null Null until the first report resolves them. */
    private ?array $reporters = null;

    /** @var WeakMap<Throwable, true> */
    private WeakMap $reported;

    public function __construct(
        private readonly DiscoveryRunner $runner,
        private readonly Container $container,
        private readonly ErrorRecorder $recorder,
    ) {
        $this->reported = new WeakMap();
    }

    /**
     * Give the exception to each reporter, and to the error recorder when it runs.
     *
     * Never throws.
     *
     * @param array<string, scalar|null> $context Flat. `source` says what caught the
     *     exception (`report`, `wp-cli`, `job`, `cron`). It wins over the context of the exception.
     */
    public function report(Throwable $e, array $context = []): void
    {
        if ($this->reported->offsetExists($e)) {
            return;
        }

        $this->reported[$e] = true;

        try {
            $context = [...self::contextOf($e), ...$context];
            $source = $context['source'] ?? null;

            $this->recorder->recordException($e, is_scalar($source) ? (string) $source : 'report');

            foreach ($this->reporters() as $reporter) {
                $this->call($reporter, $e, $context);
            }
        } catch (Throwable) {
            return;
        }
    }

    /**
     * Whether discovery found at least one reporter.
     */
    public function hasReporters(): bool
    {
        try {
            return $this->reporters() !== [];
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * The discovered reporters that also trace the runs of jobs and crons, in order of
     * class name.
     *
     * @return list<TracesJobs>
     */
    public function tracers(): array
    {
        try {
            return array_values(array_filter(
                $this->reporters(),
                static fn(ExceptionReporter $reporter): bool => $reporter instanceof TracesJobs,
            ));
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * The class names of the discovered reporters, in order of class name.
     *
     * @return list<string>
     */
    public function reporterClasses(): array
    {
        $discovery = $this->runner->getDiscoveries()[ExceptionReporterDiscovery::class] ?? null;

        if ($discovery === null) {
            return [];
        }

        $classes = [];

        foreach ($discovery->getItems() as $item) {
            $className = is_array($item) ? $item['className'] ?? null : null;

            if (is_string($className)) {
                $classes[$className] = true;
            }
        }

        ksort($classes);

        return array_keys($classes);
    }

    /**
     * The discovered reporters, resolved with the container, in order of class name.
     *
     * A reporter that the container cannot build is left out.
     *
     * @return list<ExceptionReporter>
     */
    private function reporters(): array
    {
        if ($this->reporters !== null) {
            return $this->reporters;
        }

        $reporters = [];

        foreach ($this->reporterClasses() as $className) {
            try {
                $reporter = $this->container->get($className);
            } catch (Throwable) {
                continue;
            }

            if ($reporter instanceof ExceptionReporter) {
                $reporters[] = $reporter;
            }
        }

        return $this->reporters = $reporters;
    }

    /**
     * Call one reporter. Its exception is dropped and its warnings are silenced.
     *
     * @param array<string, scalar|null> $context
     */
    private function call(ExceptionReporter $reporter, Throwable $e, array $context): void
    {
        set_error_handler(static fn(): bool => true);

        try {
            $reporter->report($e, $context);
        } catch (Throwable) {
            return;
        } finally {
            restore_error_handler();
        }
    }

    /**
     * The context that the exception gives, if it implements ProvidesContext.
     *
     * @return array<string, scalar|null>
     */
    private static function contextOf(Throwable $e): array
    {
        if (!$e instanceof ProvidesContext) {
            return [];
        }

        try {
            return $e->context();
        } catch (Throwable) {
            return [];
        }
    }
}
