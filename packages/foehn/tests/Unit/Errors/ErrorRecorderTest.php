<?php

declare(strict_types=1);

use Studiometa\Foehn\Errors\EntryBuilder;
use Studiometa\Foehn\Errors\ErrorLog;
use Studiometa\Foehn\Errors\ErrorRecorder;
use Studiometa\Foehn\Errors\RateLimit;
use Studiometa\Foehn\Errors\SourcePaths;
use Studiometa\Foehn\Trace\RequestTrace;

/**
 * A recorder whose own code is the test suite, writing to a temporary log.
 */
function testErrorRecorder(string $directory, string $root = '', ?RequestTrace $request = null): ErrorRecorder
{
    $paths = new SourcePaths($root === '' ? dirname(__DIR__, 2) : $root);
    $request ??= new RequestTrace();

    return new ErrorRecorder(new ErrorLog($directory), new EntryBuilder($paths, $request), $paths, $request);
}

describe('ErrorRecorder', function () {
    beforeEach(function () {
        wp_stub_reset();
        $this->directory = errorLogDirectory();
        $this->log = new ErrorLog($this->directory);
        $this->recorder = testErrorRecorder($this->directory);
        $this->handled = [];
        // The suite runs with a narrow mask, like WordPress with WP_DEBUG off. The
        // recorder respects the mask, so these tests widen it.
        $this->errorReporting = error_reporting(E_ALL);
    });

    afterEach(function () {
        error_reporting($this->errorReporting);
        $this->recorder->stop();
        removeErrorLogDirectory($this->directory);
    });

    it('records a warning of the theme, and gives it to the handler that was there before', function () {
        // The handler before it answers true, so PHPUnit never sees the warning.
        set_error_handler(function (int $type, string $message): bool {
            $this->handled[] = $message;

            return true;
        });

        try {
            $this->recorder->start();
            trigger_error('A warning of the theme', E_USER_WARNING);
            $this->recorder->stop();
        } finally {
            restore_error_handler();
        }

        $entries = $this->log->entries();

        expect($this->handled)->toBe(['A warning of the theme']);
        expect($entries)->toHaveCount(1);
        expect($entries[0]['level'])->toBe('warning');
        expect($entries[0]['exception.type'])->toBe('E_USER_WARNING');
        expect($entries[0]['exception.message'])->toBe('A warning of the theme');
        expect($entries[0]['file'])->toBe('tests/Unit/Errors/ErrorRecorderTest.php');
    });

    it('does not record a warning outside the theme', function () {
        $recorder = testErrorRecorder($this->directory, '/srv/other-theme');

        expect($recorder->handleError(E_WARNING, 'Elsewhere', __FILE__, __LINE__))->toBeFalse();
        expect($this->log->entries())->toBe([]);
    });

    it('does not record a warning silenced with @, nor a deprecation', function () {
        $previous = error_reporting(E_ERROR);

        try {
            $this->recorder->handleError(E_WARNING, 'Silenced', __FILE__, __LINE__);
        } finally {
            error_reporting($previous);
        }

        $this->recorder->handleError(E_DEPRECATED, 'Deprecated', __FILE__, __LINE__);

        expect($this->log->entries())->toBe([]);
    });

    it('records a notice once per request, and at most a fixed number of errors', function () {
        $this->recorder->handleError(E_NOTICE, 'Again', __FILE__, 10);
        $this->recorder->handleError(E_NOTICE, 'Again', __FILE__, 10);

        expect($this->log->entries())->toHaveCount(1);
        expect($this->log->entries()[0]['level'])->toBe('notice');

        for ($line = 0; $line < 30; $line++) {
            $this->recorder->handleError(E_WARNING, 'Many', __FILE__, $line);
        }

        expect($this->log->entries())->toHaveCount(ErrorRecorder::MAX_PER_REQUEST);
    });

    it('records an uncaught exception, then gives it to the handler that was there before', function () {
        set_exception_handler(function (Throwable $throwable): void {
            $this->handled[] = $throwable->getMessage();
        });

        try {
            $this->recorder->start();
            $this->recorder->handleException(new LogicException('Uncaught here'));
        } finally {
            $this->recorder->stop();
            restore_exception_handler();
        }

        expect($this->handled)->toBe(['Uncaught here']);
        expect($this->log->entries()[0]['exception.type'])->toBe(LogicException::class);
        expect($this->log->entries()[0]['level'])->toBe('exception');
    });

    it('throws the exception again when no handler was there before, so PHP ends the request', function () {
        $this->recorder->start();
        $exception = new RuntimeException('No handler');

        expect(fn() => $this->recorder->handleException($exception))->toThrow($exception);
        expect($this->log->entries())->toHaveCount(1);
    });

    it('records an exception that WP-CLI caught, and only while it is started', function () {
        $this->recorder->recordException(new RuntimeException('Before start'));
        $this->recorder->start();
        $this->recorder->recordException(new RuntimeException('Caught by WP-CLI'));

        expect(array_column($this->log->entries(), 'exception.message'))->toBe(['Caught by WP-CLI']);
        expect($this->log->entries()[0]['level'])->toBe('exception');
        expect($this->log->entries()[0]['exception.type'])->toBe(RuntimeException::class);
    });

    it('adds no warning of its own when it cannot write the log', function () {
        // A file where the log directory should be: mkdir() fails with a warning.
        touch($this->directory);
        $recorder = testErrorRecorder($this->directory . '/errors');

        set_error_handler(function (int $type, string $message): bool {
            $this->handled[] = $message;

            return true;
        });
        set_exception_handler(function (Throwable $throwable): void {
            $this->handled[] = $throwable->getMessage();
        });

        try {
            $recorder->start();
            $recorder->handleException(new LogicException('Uncaught here'));
            $recorder->handleShutdown(['type' => E_ERROR, 'message' => 'Fatal here', 'file' => __FILE__, 'line' => 1]);
        } finally {
            $recorder->stop();
            restore_exception_handler();
            restore_error_handler();
            unlink($this->directory);
        }

        expect($this->handled)->toBe(['Uncaught here']);
    });

    it('records the fatal error that ended the request, without the stack trace in its message', function () {
        $this->recorder->start();
        $this->recorder->handleShutdown([
            'type' => E_ERROR,
            'message' => "Allowed memory size exhausted\nStack trace:\n#0 {main}",
            'file' => '/srv/site/web/wp/wp-includes/plugin.php',
            'line' => 20,
        ]);

        $entry = $this->log->entries()[0];

        expect($entry['level'])->toBe('fatal');
        expect($entry['exception.type'])->toBe('E_ERROR');
        expect($entry['exception.message'])->toBe('Allowed memory size exhausted');
        expect($entry['file'])->toBe('/srv/site/web/wp/wp-includes/plugin.php');
    });

    it('records nothing at shutdown for a warning, or for an exception it recorded already', function () {
        set_exception_handler(static fn() => null);

        try {
            $this->recorder->start();
            $this->recorder->handleShutdown(['type' => E_WARNING, 'message' => 'Not fatal', 'file' => '', 'line' => 0]);
            $this->recorder->handleException(new RuntimeException('Once'));
            $this->recorder->handleShutdown([
                'type' => E_ERROR,
                'message' => 'Uncaught RuntimeException: Once',
                'file' => __FILE__,
                'line' => 1,
            ]);
        } finally {
            $this->recorder->stop();
            restore_exception_handler();
        }

        expect(array_column($this->log->entries(), 'exception.message'))->toBe(['Once']);
    });

    it('records nothing at shutdown once stopped', function () {
        $this->recorder->handleShutdown(['type' => E_ERROR, 'message' => 'After stop', 'file' => '', 'line' => 0]);

        expect($this->log->entries())->toBe([]);
    });

    it('writes the view Timber rendered last, its context keys and the id of a traced request', function () {
        $request = new RequestTrace();
        $recorder = testErrorRecorder($this->directory, request: $request);
        $request->begin('a1b2c3');
        $request->onRenderData(['post' => 1, 'site' => 2], 'pages/page.twig');

        $recorder->handleError(E_WARNING, 'In a view', __FILE__, __LINE__);
        $entry = $this->log->entries()[0];

        expect($entry['view'])->toBe('pages/page.twig');
        expect($entry['context'])->toBe(['post', 'site']);
        expect($entry['http.request.id'])->toBe('a1b2c3');
    });

    it('writes one fingerprint at most 10 times per minute, for all requests together', function () {
        $paths = new SourcePaths(dirname(__DIR__, 2));
        $limit = RateLimit::forLog($this->log);

        // Each recorder is one request: the same warning on 12 pages.
        foreach (range(1, 12) as $_) {
            $request = new RequestTrace();
            new ErrorRecorder($this->log, new EntryBuilder($paths, $request), $paths, $request, $limit)->handleError(
                E_WARNING,
                'On each page',
                __FILE__,
                10,
            );
        }

        expect($this->log->entries())->toHaveCount(RateLimit::PER_MINUTE);
    });

    it('does not limit a signed request', function () {
        $paths = new SourcePaths(dirname(__DIR__, 2));
        $limit = RateLimit::forLog($this->log);

        foreach (range(1, 12) as $index) {
            $request = new RequestTrace();
            $request->begin(sprintf('%06x', $index), signed: true);
            new ErrorRecorder($this->log, new EntryBuilder($paths, $request), $paths, $request, $limit)->handleError(
                E_WARNING,
                'On each page',
                __FILE__,
                10,
            );
        }

        expect($this->log->entries())->toHaveCount(12);
    });

    it('starts once, and listens to the views Timber renders', function () {
        $this->recorder->start();
        $this->recorder->start();

        expect($this->recorder->isStarted())->toBeTrue();
        expect(wp_stub_get_calls('add_filter'))->toHaveCount(1);
        expect(wp_stub_get_calls('add_filter')[0]['args']['hook'])->toBe('timber/loader/render_data');
    });
});
