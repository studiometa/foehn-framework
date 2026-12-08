<?php

declare(strict_types=1);

use Sentry\ClientBuilder;
use Sentry\Event;
use Sentry\SentrySdk;
use Studiometa\Foehn\Config\FoehnConfig;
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
