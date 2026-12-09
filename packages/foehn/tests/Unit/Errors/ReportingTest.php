<?php

declare(strict_types=1);

use Studiometa\Foehn\Contracts\ProvidesContext;
use Studiometa\Foehn\Discovery\ExceptionReporterDiscovery;
use Studiometa\Foehn\Errors\ErrorLog;
use Studiometa\Foehn\Errors\ErrorRecorder;
use Studiometa\Foehn\Errors\Reporting;
use Tempest\Discovery\DiscoveryItems;
use Tests\Fixtures\Reporters\OrderFailed;
use Tests\Fixtures\Reporters\RecordingReporter;
use Tests\Fixtures\Reporters\ReportLog;
use Tests\Fixtures\Reporters\ThrowingReporter;
use Tests\Fixtures\Reporters\WarningReporter;

/**
 * A Reporting over the reporters of tests/Fixtures/Reporters, or over an app without
 * a reporter.
 */
function testReporting(ErrorRecorder $recorder, bool $withReporters = true): Reporting
{
    $container = bootTestContainer();
    $app = $withReporters ? testFixturePath('Reporters') : testAppPath();

    return new Reporting(testDiscoveryRunner($container, $app), $container, $recorder);
}

describe('Reporting', function () {
    beforeEach(function () {
        wp_stub_reset();
        ReportLog::$reports = [];
        $this->directory = errorLogDirectory();
        $this->log = new ErrorLog($this->directory);
        $this->recorder = testErrorRecorder($this->directory);
    });

    afterEach(function () {
        $this->recorder->stop();
        removeErrorLogDirectory($this->directory);
        ReportLog::$reports = [];
        tearDownTestContainer();
    });

    it('gives the exception and its context to each reporter, in order of class name', function () {
        testReporting($this->recorder)->report(new RuntimeException('Payment failed'), [
            'source' => 'report',
            'order' => 7,
        ]);

        expect(array_column(ReportLog::$reports, 'reporter'))->toBe([
            RecordingReporter::class,
            ThrowingReporter::class,
            WarningReporter::class,
        ]);
        expect(ReportLog::$reports[0]['message'])->toBe('Payment failed');
        expect(ReportLog::$reports[0]['context'])->toBe(['source' => 'report', 'order' => 7]);
    });

    it('never throws, and runs the next reporter when one throws or warns', function () {
        // The suite fails on a warning: a warning of WarningReporter that got out would fail this test.
        $reporting = testReporting($this->recorder);

        expect(fn() => $reporting->report(new RuntimeException('Still reported')))->not->toThrow(Throwable::class);
        expect(ReportLog::$reports)->toHaveCount(3);
        expect(ReportLog::$reports[2]['reporter'])->toBe(WarningReporter::class);
    });

    it('gives each exception object to each reporter once', function () {
        $reporting = testReporting($this->recorder);
        $exception = new RuntimeException('Reported twice');

        $reporting->report($exception, ['source' => 'report']);
        $reporting->report($exception, ['source' => 'wp-cli']);
        $reporting->report(new RuntimeException('Reported twice'));

        expect(array_column(ReportLog::$reports, 'reporter'))->toBe([
            RecordingReporter::class,
            ThrowingReporter::class,
            WarningReporter::class,
            RecordingReporter::class,
            ThrowingReporter::class,
            WarningReporter::class,
        ]);
        expect(ReportLog::$reports[0]['context'])->toBe(['source' => 'report']);
    });

    it('merges the context of the exception, and the context of the caller wins', function () {
        testReporting($this->recorder)->report(new OrderFailed('Declined'), ['source' => 'report', 'order' => 7]);

        expect(ReportLog::$reports[0]['context'])->toBe(['order' => 7, 'gateway' => 'stripe', 'source' => 'report']);
    });

    it('records the exception as handled when the recorder runs', function () {
        $this->recorder->start();

        testReporting($this->recorder)->report(new RuntimeException('Handled'), ['source' => 'report']);

        $entries = $this->log->entries();

        expect($entries)->toHaveCount(1);
        expect($entries[0]['level'])->toBe('exception');
        expect($entries[0]['handled'])->toBeTrue();
        expect($entries[0]['source'])->toBe('report');
        expect($entries[0]['exception.message'])->toBe('Handled');
    });

    it('records the exception with no reporter', function () {
        $this->recorder->start();
        $reporting = testReporting($this->recorder, withReporters: false);

        $reporting->report(new RuntimeException('Only recorded'), ['source' => 'report']);

        expect($reporting->hasReporters())->toBeFalse();
        expect(array_column($this->log->entries(), 'exception.message'))->toBe(['Only recorded']);
    });

    it('does nothing with no reporter and the recorder off, and does not write to error_log()', function () {
        $file = $this->directory . '-php.log';
        $previous = ini_set('error_log', $file);

        try {
            testReporting($this->recorder, withReporters: false)->report(new RuntimeException('Nowhere'));
        } finally {
            ini_set('error_log', (string) $previous);
        }

        expect($file)->not->toBeFile();
        expect($this->log->entries())->toBe([]);
        expect(ReportLog::$reports)->toBe([]);
    });

    it('says whether discovery found a reporter', function () {
        expect(testReporting($this->recorder)->hasReporters())->toBeTrue();
    });

    it('leaves out an item that does not name an ExceptionReporter the container can build', function () {
        $container = bootTestContainer();
        $runner = testDiscoveryRunner($container, testFixturePath('Reporters'));
        $runner->getDiscoveries()[ExceptionReporterDiscovery::class]->setItems(new DiscoveryItems([
            'app' => [
                'not-an-array',
                ['className' => 7],
                ['className' => 'Tests\Fixtures\Reporters\Missing'],
                ['className' => stdClass::class],
                ['className' => RecordingReporter::class],
            ],
        ]));

        new Reporting($runner, $container, $this->recorder)->report(new RuntimeException('Filtered'));

        expect(array_column(ReportLog::$reports, 'reporter'))->toBe([RecordingReporter::class]);
    });

    it('has no reporter and still records when discovery fails', function () {
        $this->recorder->start();
        $broken = function (): Reporting {
            $container = bootTestContainer();
            $container->singleton(ExceptionReporterDiscovery::class, fn() => throw new RuntimeException('Broken'));

            return new Reporting(
                testDiscoveryRunner($container, testFixturePath('Reporters')),
                $container,
                $this->recorder,
            );
        };

        $broken()->report(new RuntimeException('Recorded'));

        expect($broken()->hasReporters())->toBeFalse();
        expect(array_column($this->log->entries(), 'exception.message'))->toBe(['Recorded']);
        expect(ReportLog::$reports)->toBe([]);
    });

    it('reports with the context of the caller when the context of the exception throws', function () {
        $exception = new class('No context') extends RuntimeException implements ProvidesContext {
            public function context(): array
            {
                throw new LogicException('Broken context');
            }
        };

        testReporting($this->recorder)->report($exception, ['order' => 7]);

        expect(ReportLog::$reports[0]['context'])->toBe(['order' => 7]);
    });

    it('records the source as report when the source is not a scalar', function () {
        $this->recorder->start();

        testReporting($this->recorder, withReporters: false)->report(new RuntimeException('No source'), [
            'source' => null,
        ]);

        expect($this->log->entries()[0]['source'])->toBe('report');
    });

    it('gives the class names of the discovered reporters, in order of class name', function () {
        expect(testReporting($this->recorder)->reporterClasses())->toBe([
            RecordingReporter::class,
            ThrowingReporter::class,
            WarningReporter::class,
        ]);
        expect(testReporting($this->recorder, withReporters: false)->reporterClasses())->toBe([]);
    });
});

describe('ErrorRecorder and the reporters', function () {
    beforeEach(function () {
        ReportLog::$reports = [];
        $this->directory = errorLogDirectory();
        $this->recorder = testErrorRecorder($this->directory);
    });

    afterEach(function () {
        $this->recorder->stop();
        removeErrorLogDirectory($this->directory);
        tearDownTestContainer();
    });

    it('does not give an uncaught exception to the reporters', function () {
        // Resolved, so the reporters exist: the recorder still does not call them.
        expect(testReporting($this->recorder)->hasReporters())->toBeTrue();

        $this->recorder->start();
        $exception = new RuntimeException('Uncaught');

        expect(fn() => $this->recorder->handleException($exception))->toThrow($exception);
        expect(ReportLog::$reports)->toBe([]);
        expect(new ErrorLog($this->directory)->entries()[0]['handled'])->toBeFalse();
    });
});
