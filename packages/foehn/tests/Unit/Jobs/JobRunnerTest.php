<?php

declare(strict_types=1);

use Studiometa\Foehn\Errors\ErrorLog;
use Studiometa\Foehn\Errors\Reporting;
use Studiometa\Foehn\Jobs\JobRegistry;
use Studiometa\Foehn\Jobs\JobRunner;
use Studiometa\Foehn\Jobs\JobSerializer;
use Tests\Fixtures\CronFixture;
use Tests\Fixtures\JobDtoFixture;
use Tests\Fixtures\JobHandlerFixture;
use Tests\Fixtures\Reporters\RecordingReporter;
use Tests\Fixtures\Reporters\ReportLog;

/**
 * A class that throws when it runs, as a failing job handler or cron does.
 */
function throwingJobClass(Throwable $exception): object
{
    return new class($exception) {
        public function __construct(
            private readonly Throwable $exception,
        ) {}

        public function __invoke(mixed ...$arguments): void
        {
            throw $this->exception;
        }
    };
}

/**
 * What RecordingReporter got: one reporter is enough to read the context.
 *
 * @return list<array{reporter: class-string, message: string, context: array<string, scalar|null>}>
 */
function recordedReports(): array
{
    return array_values(array_filter(
        ReportLog::$reports,
        static fn(array $report): bool => $report['reporter'] === RecordingReporter::class,
    ));
}

describe('JobRunner', function () {
    beforeEach(function () {
        wp_stub_reset();
        ReportLog::$reports = [];
        $this->directory = errorLogDirectory();
        $this->recorder = testErrorRecorder($this->directory);
        $this->container = bootTestContainer();
        $this->container->singleton(
            Reporting::class,
            fn() => new Reporting(
                testDiscoveryRunner($this->container, testFixturePath('Reporters')),
                $this->container,
                $this->recorder,
            ),
        );
        $this->registry = new JobRegistry();
        $this->runner = new JobRunner($this->registry, $this->container);
        $this->registry->register(JobDtoFixture::class, JobHandlerFixture::class, 'foehn/import', 'imports');
        $this->registry->registerCron('foehn/cleanup', CronFixture::class, 'maintenance');
    });

    afterEach(function () {
        $this->recorder->stop();
        removeErrorLogDirectory($this->directory);
        ReportLog::$reports = [];
        tearDownTestContainer();
    });

    it('runs the handler of the job in the payload', function () {
        $received = null;
        $instance = new class($received) {
            public function __construct(
                private ?object &$received,
            ) {}

            public function __invoke(JobDtoFixture $job): void
            {
                $this->received = $job;
            }
        };
        $this->container->singleton(JobHandlerFixture::class, fn() => $instance);

        $this->runner->runJob(JobSerializer::serialize(new JobDtoFixture(42, 'csv')));

        expect($received)->toEqual(new JobDtoFixture(42, 'csv'));
        expect(ReportLog::$reports)->toBe([]);
    });

    it('reports the original exception of a job with the job context, and throws it again', function () {
        $exception = new RuntimeException('Import failed');
        $this->container->singleton(JobHandlerFixture::class, fn() => throwingJobClass($exception));
        $this->runner->beginAction(17);

        expect(fn() => $this->runner->runJob(JobSerializer::serialize(new JobDtoFixture(42, 'csv'))))
            ->toThrow($exception);
        expect(recordedReports())->toBe([[
            'reporter' => RecordingReporter::class,
            'message' => 'Import failed',
            'context' => [
                'source' => 'job',
                'job.class' => JobHandlerFixture::class,
                'job.hook' => 'foehn/import',
                'job.group' => 'imports',
                'action_id' => 17,
            ],
        ]]);
    });

    it('reports a job that no handler handles', function () {
        expect(fn() => $this->runner->runJob(['__class' => 'App\Jobs\Deleted', '__data' => []]))
            ->toThrow(RuntimeException::class, 'No #[AsJob] class handles the job App\Jobs\Deleted.');
        expect(recordedReports()[0]['context'])->toBe([
            'source' => 'job',
            'job.class' => null,
            'job.hook' => null,
            'job.group' => null,
            'action_id' => null,
        ]);
    });

    it('runs the cron class of the current hook', function () {
        $runs = 0;
        $instance = new class($runs) {
            public function __construct(
                private int &$runs,
            ) {}

            public function __invoke(): void
            {
                $this->runs++;
            }
        };
        $this->container->singleton(CronFixture::class, fn() => $instance);
        $GLOBALS['wp_stub_current_action'] = 'foehn/cleanup';

        $this->runner->runCron();

        expect($runs)->toBe(1);
    });

    it('reports the original exception of a cron with the cron context, and throws it again', function () {
        $exception = new LogicException('Cleanup failed');
        $this->container->singleton(CronFixture::class, fn() => throwingJobClass($exception));
        $GLOBALS['wp_stub_current_action'] = 'foehn/cleanup';
        $this->runner->beginAction('23');

        expect(fn() => $this->runner->runCron())->toThrow($exception);
        expect(recordedReports())->toBe([[
            'reporter' => RecordingReporter::class,
            'message' => 'Cleanup failed',
            'context' => [
                'source' => 'cron',
                'job.class' => CronFixture::class,
                'job.hook' => 'foehn/cleanup',
                'job.group' => 'maintenance',
                'action_id' => 23,
            ],
        ]]);
    });

    it('runs every cron class of a shared hook, and reports the class that throws', function () {
        $runs = 0;
        $instance = new class($runs) {
            public function __construct(
                private int &$runs,
            ) {}

            public function __invoke(): void
            {
                $this->runs++;
            }
        };
        $this->registry->registerCron('foehn/cleanup', JobHandlerFixture::class, 'other');
        $this->container->singleton(CronFixture::class, fn() => $instance);
        $this->container->singleton(JobHandlerFixture::class, fn() => throwingJobClass(new LogicException('Second')));
        $GLOBALS['wp_stub_current_action'] = 'foehn/cleanup';

        expect(fn() => $this->runner->runCron())->toThrow(LogicException::class, 'Second');
        expect($runs)->toBe(1);
        expect(recordedReports()[0]['context']['job.class'])->toBe(JobHandlerFixture::class);
        expect(recordedReports()[0]['context']['job.group'])->toBe('other');
    });

    it('reports a hook that no cron class runs on', function () {
        $GLOBALS['wp_stub_current_action'] = 'foehn/deleted';

        expect(fn() => $this->runner->runCron())
            ->toThrow(RuntimeException::class, 'No #[AsCron] class runs on the hook foehn/deleted.');
        expect(recordedReports()[0]['context'])->toBe([
            'source' => 'cron',
            'job.class' => null,
            'job.hook' => 'foehn/deleted',
            'job.group' => null,
            'action_id' => null,
        ]);
    });

    it('gives no action ID once Action Scheduler ended the action', function () {
        $this->container->singleton(CronFixture::class, fn() => throwingJobClass(new RuntimeException('Later')));
        $GLOBALS['wp_stub_current_action'] = 'foehn/cleanup';
        $this->runner->beginAction(5);
        $this->runner->endAction();

        expect(fn() => $this->runner->runCron())->toThrow(RuntimeException::class);
        expect(recordedReports()[0]['context']['action_id'])->toBeNull();
    });

    it('records the exception of a job as handled when the recorder runs', function () {
        $this->recorder->start();
        $this->container->singleton(JobHandlerFixture::class, fn() => throwingJobClass(
            new RuntimeException('Recorded'),
        ));

        expect(fn() => $this->runner->runJob(JobSerializer::serialize(new JobDtoFixture(1, 'csv'))))
            ->toThrow(RuntimeException::class);

        $entries = new ErrorLog($this->directory)->entries();

        expect($entries)->toHaveCount(1);
        expect($entries[0]['message'])->toBe('Recorded');
        expect($entries[0]['handled'])->toBeTrue();
        expect($entries[0]['source'])->toBe('job');
    });

    it('reports an exception once when WP-CLI then sees it', function () {
        $exception = new RuntimeException('Seen twice');
        $this->container->singleton(JobHandlerFixture::class, fn() => throwingJobClass($exception));

        try {
            $this->runner->runJob(JobSerializer::serialize(new JobDtoFixture(1, 'csv')));
        } catch (RuntimeException $caught) {
            $this->container->get(Reporting::class)->report($caught, ['source' => 'wp-cli']);
        }

        expect(recordedReports())->toHaveCount(1);
        expect(recordedReports()[0]['context']['source'])->toBe('job');
    });

    it('registers the Action Scheduler listeners once', function () {
        $this->runner->listen();
        $this->runner->listen();

        $calls = wp_stub_get_calls('add_action');

        expect(array_map(static fn(array $call): array => [
            $call['args']['hook'],
            $call['args']['callback'],
        ], $calls))->toBe([
            ['action_scheduler_begin_execute', [$this->runner, 'beginAction']],
            ['action_scheduler_after_execute', [$this->runner, 'endAction']],
            ['action_scheduler_failed_execution', [$this->runner, 'endAction']],
        ]);
    });
});
