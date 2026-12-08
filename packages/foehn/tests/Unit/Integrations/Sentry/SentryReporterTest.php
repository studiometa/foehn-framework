<?php

declare(strict_types=1);

use Sentry\ClientBuilder;
use Sentry\Event;
use Sentry\EventType;
use Sentry\SentrySdk;
use Sentry\Tracing\TransactionContext;
use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Jobs\CronMonitor;
use Studiometa\Foehn\Jobs\JobRun;
use Tests\Fixtures\Integrations\Sentry\MemoryTransport;
use Tests\Fixtures\Integrations\Sentry\Sentry;
use Tests\Fixtures\Integrations\Sentry\SentryWithoutSdk;

/**
 * Run a callback and return the E_USER_NOTICE messages it raised.
 *
 * @return list<string>
 */
function sentryNotices(callable $callback): array
{
    $notices = [];

    set_error_handler(function (int $errno, string $errstr) use (&$notices): bool {
        $notices[] = $errstr;

        return true;
    }, E_USER_NOTICE);

    try {
        $callback();
    } finally {
        restore_error_handler();
    }

    return $notices;
}

/**
 * The one event the transport got.
 */
function sentryEvent(MemoryTransport $transport): Event
{
    expect($transport->events)->toHaveCount(1);

    return $transport->events[0];
}

describe('SentryReporter', function () {
    beforeEach(function () {
        $this->transport = new MemoryTransport();
        $client = ClientBuilder::create(['default_integrations' => false])->setTransport($this->transport)->getClient();

        // What wp-sentry or `\Sentry\init()` does before Føhn boots.
        SentrySdk::init()->bindClient($client);
    });

    afterEach(function () {
        SentrySdk::init();
    });

    it('sends a reported exception as handled, with the foehn context and the source tag', function () {
        new Sentry(new FoehnConfig())->report(new RuntimeException('Payment failed'), [
            'order' => 7,
            'source' => 'report',
        ]);

        $event = sentryEvent($this->transport);

        expect($event->getContexts()['foehn'] ?? null)->toBe(['order' => 7, 'source' => 'report']);
        expect($event->getTags())->toBe(['foehn.source' => 'report']);
        expect($event->getExceptions()[0]->getValue())->toBe('Payment failed');
        expect($event->getExceptions()[0]->getMechanism()?->isHandled())->toBeTrue();
    });

    it('sends an exception of a job as unhandled, with the job.class tag', function () {
        new Sentry(new FoehnConfig())->report(new RuntimeException('Import failed'), [
            'source' => 'job',
            'job.class' => 'App\Jobs\ImportProducts',
        ]);

        $event = sentryEvent($this->transport);

        expect($event->getTags())->toBe(['foehn.source' => 'job', 'job.class' => 'App\Jobs\ImportProducts']);
        expect($event->getExceptions()[0]->getMechanism()?->isHandled())->toBeFalse();
    });

    it('sends an exception that WP-CLI caught as unhandled', function () {
        new Sentry(new FoehnConfig())->report(new RuntimeException('Command failed'), ['source' => 'wp-cli']);

        expect(sentryEvent($this->transport)->getExceptions()[0]->getMechanism()?->isHandled())->toBeFalse();
    });

    it('keeps the tags and the context out of the scope of the next event', function () {
        new Sentry(new FoehnConfig())->report(new RuntimeException('Payment failed'), ['source' => 'report']);
        SentrySdk::getCurrentHub()->captureMessage('Later');

        expect($this->transport->events)->toHaveCount(2);
        expect($this->transport->events[1]->getTags())->toBe([]);
        expect($this->transport->events[1]->getContexts())->not->toHaveKey('foehn');
    });

    it('does nothing when the SDK has no client', function () {
        SentrySdk::init();

        new Sentry(new FoehnConfig())->report(new RuntimeException('Payment failed'), ['source' => 'report']);

        expect($this->transport->events)->toBe([]);
    });

    it('does nothing without the SDK, and gives a notice in debug mode only', function () {
        $quiet = sentryNotices(fn() => new SentryWithoutSdk(new FoehnConfig())->report(
            new RuntimeException('Payment failed'),
            ['source' => 'report'],
        ));
        $debug = sentryNotices(fn() => new SentryWithoutSdk(new FoehnConfig(debug: true)));

        expect($this->transport->events)->toBe([]);
        expect($quiet)->toBe([]);
        expect($debug)->toBe([
            '[Foehn] ' . SentryWithoutSdk::class . ' reports nothing: sentry/sentry is not installed.',
        ]);
    });

    it('gives no notice when the SDK is installed', function () {
        expect(sentryNotices(fn() => new Sentry(new FoehnConfig(debug: true))))->toBe([]);
    });
});

/**
 * Trace a run with the Sentry adapter: the work reports its exception through the
 * adapter, as `JobRunner` does inside the traces.
 */
function sentryTrace(JobRun $run, ?Throwable $exception = null): void
{
    $reporter = new Sentry(new FoehnConfig());

    $reporter->trace($run, static function () use ($reporter, $run, $exception): void {
        if ($exception === null) {
            return;
        }

        $reporter->report($exception, ['source' => $run->source, 'job.class' => $run->className]);

        throw $exception;
    });
}

/**
 * The events the transport got, of one type.
 *
 * @return list<Event>
 */
function sentryEventsOfType(MemoryTransport $transport, EventType $type): array
{
    return array_values(array_filter($transport->events, static fn(Event $event): bool => $event->getType() === $type));
}

describe('SentryReporter traces', function () {
    beforeEach(function () {
        $GLOBALS['wp_stub_timezone'] = 'Europe/Paris';
        $this->transport = new MemoryTransport();
        $client = ClientBuilder::create([
            'default_integrations' => false,
            'traces_sample_rate' => 1.0,
        ])->setTransport($this->transport)->getClient();

        SentrySdk::init()->bindClient($client);
    });

    afterEach(function () {
        unset($GLOBALS['wp_stub_timezone']);
        SentrySdk::init();
    });

    it('sends a transaction for each run of a job, named after the handler class', function () {
        sentryTrace(
            new JobRun('job', 'App\Jobs\ImportProductsHandler', 'foehn/app/jobs/import_products', 'imports', 17),
        );

        $transactions = sentryEventsOfType($this->transport, EventType::transaction());

        expect($transactions)->toHaveCount(1);
        expect($transactions[0]->getTransaction())->toBe('App\Jobs\ImportProductsHandler');
        expect($transactions[0]->getContexts()['trace']['op'] ?? null)->toBe('queue.process');
        expect($transactions[0]->getContexts()['trace']['status'] ?? null)->toBe('ok');
        expect($transactions[0]->getContexts()['trace']['data'] ?? null)->toBe([
            'messaging.system' => 'action_scheduler',
            'messaging.destination.name' => 'imports',
            'messaging.message.id' => '17',
            'job.hook' => 'foehn/app/jobs/import_products',
        ]);
        expect($transactions[0]->getContexts()['trace']['tags'] ?? null)->toBe([
            'foehn.source' => 'job',
            'job.class' => 'App\Jobs\ImportProductsHandler',
        ]);
        expect(SentrySdk::getCurrentHub()->getSpan())->toBeNull();
    });

    it('sends a failed cron as a transaction with an error status, linked to its error event', function () {
        $exception = new RuntimeException('Cleanup failed');

        expect(fn() => sentryTrace(new JobRun('cron', 'App\Jobs\Cleanup', 'foehn/app/jobs/cleanup'), $exception))
            ->toThrow($exception);

        $transactions = sentryEventsOfType($this->transport, EventType::transaction());
        $errors = sentryEventsOfType($this->transport, EventType::event());

        expect($transactions[0]->getContexts()['trace']['op'] ?? null)->toBe('cron.run');
        expect($transactions[0]->getContexts()['trace']['status'] ?? null)->toBe('internal_error');
        expect($errors)->toHaveCount(1);
        expect($errors[0]->getContexts()['trace']['trace_id'] ?? null)
            ->toBe($transactions[0]->getContexts()['trace']['trace_id'] ?? false);
    });

    it('adds a child span to the transaction that already runs', function () {
        $hub = SentrySdk::getCurrentHub();
        $request = $hub->startTransaction(TransactionContext::make()->setName('wp-cli'));
        $hub->setSpan($request);

        sentryTrace(new JobRun('job', 'App\Jobs\ImportProductsHandler', 'foehn/app/jobs/import_products', 'imports'));

        expect($hub->getSpan())->toBe($request);

        $request->finish();
        $transactions = sentryEventsOfType($this->transport, EventType::transaction());

        expect($transactions)->toHaveCount(1);
        expect($transactions[0]->getTransaction())->toBe('wp-cli');
        expect($transactions[0]->getSpans()[0]->getOp())->toBe('queue.process');
        expect($transactions[0]->getSpans()[0]->getDescription())->toBe('App\Jobs\ImportProductsHandler');
    });

    it('sends an in-progress check-in, then ok, for a monitored interval in minutes', function () {
        sentryTrace(
            new JobRun(
                'cron',
                'App\Jobs\ImportProducts',
                'foehn/app/jobs/import_products',
                monitor: new CronMonitor('import-products', intervalSeconds: 5400),
            ),
        );

        $checkIns = array_map(
            static fn(Event $event) => $event->getCheckIn(),
            sentryEventsOfType($this->transport, EventType::checkIn()),
        );

        expect($checkIns)->toHaveCount(2);
        expect($checkIns[0]?->getMonitorSlug())->toBe('import-products');
        expect((string) $checkIns[0]?->getStatus())->toBe('in_progress');
        expect((string) $checkIns[1]?->getStatus())->toBe('ok');
        expect($checkIns[1]?->getId())->toBe($checkIns[0]?->getId());

        $config = $checkIns[0]?->getMonitorConfig();

        expect($config?->getSchedule()->getType())->toBe('interval');
        expect($config?->getSchedule()->getValue())->toBe(90);
        expect((string) $config?->getSchedule()->getUnit())->toBe('minute');
        expect($config?->getTimezone())->toBe('Europe/Paris');
        expect(sentryEventsOfType($this->transport, EventType::transaction()))->toHaveCount(1);
    });

    it('sends an error check-in for a monitored cron expression that fails', function () {
        $exception = new LogicException('Purge failed');

        expect(fn() => sentryTrace(
            new JobRun(
                'cron',
                'App\Jobs\Purge',
                'foehn/app/jobs/purge',
                monitor: new CronMonitor('purge', expression: '0 0 * * *'),
            ),
            $exception,
        ))
            ->toThrow($exception);

        $checkIns = array_map(
            static fn(Event $event) => $event->getCheckIn(),
            sentryEventsOfType($this->transport, EventType::checkIn()),
        );

        expect((string) $checkIns[1]?->getStatus())->toBe('error');
        expect($checkIns[0]?->getMonitorConfig()?->getSchedule()->getType())->toBe('crontab');
        expect($checkIns[0]?->getMonitorConfig()?->getSchedule()->getValue())->toBe('0 0 * * *');
    });

    it('gives Sentry the Etc/GMT zone of a site set to a whole UTC offset', function (string $offset, ?string $zone) {
        $GLOBALS['wp_stub_timezone'] = $offset;

        sentryTrace(
            new JobRun(
                'cron',
                'App\Jobs\Purge',
                'foehn/app/jobs/purge',
                monitor: new CronMonitor('purge', expression: '0 0 * * *'),
            ),
        );

        $checkIn = sentryEventsOfType($this->transport, EventType::checkIn())[0]->getCheckIn();

        expect($checkIn?->getMonitorConfig()?->getTimezone())->toBe($zone);
    })->with([
        'east of UTC' => ['+02:00', 'Etc/GMT-2'],
        'west of UTC' => ['-05:00', 'Etc/GMT+5'],
        'UTC' => ['+00:00', 'UTC'],
        'half an hour' => ['+05:30', null],
    ]);

    it('runs the work and sends nothing when the SDK has no client', function () {
        SentrySdk::init();
        $ran = false;

        new Sentry(new FoehnConfig())->trace(
            new JobRun('cron', 'App\Jobs\Purge', 'foehn/app/jobs/purge', monitor: new CronMonitor('purge', 3600)),
            static function () use (&$ran): void {
                $ran = true;
            },
        );

        expect($ran)->toBeTrue();
        expect($this->transport->events)->toBe([]);
    });

    it('runs the work and sends nothing without the SDK', function () {
        $ran = false;

        new SentryWithoutSdk(new FoehnConfig())->trace(
            new JobRun('cron', 'App\Jobs\Purge', 'foehn/app/jobs/purge', monitor: new CronMonitor('purge', 3600)),
            static function () use (&$ran): void {
                $ran = true;
            },
        );

        expect($ran)->toBeTrue();
        expect($this->transport->events)->toBe([]);
    });
});
