<?php

declare(strict_types=1);

use Studiometa\Foehn\Errors\ErrorLog;
use Studiometa\Foehn\Errors\ErrorRecorder;
use Studiometa\Foehn\Errors\Reporting;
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
        expect($entries[0]['message'])->toBe('Handled');
    });

    it('records the exception with no reporter', function () {
        $this->recorder->start();
        $reporting = testReporting($this->recorder, withReporters: false);

        $reporting->report(new RuntimeException('Only recorded'), ['source' => 'report']);

        expect($reporting->hasReporters())->toBeFalse();
        expect(array_column($this->log->entries(), 'message'))->toBe(['Only recorded']);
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
