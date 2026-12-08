<?php

declare(strict_types=1);

use Studiometa\Foehn\Errors\ErrorLog;
use Studiometa\Foehn\Errors\WpCliLogger;
use Tests\Fixtures\Reporters\ReportLog;

/**
 * A WP-CLI logger that keeps what it is given.
 */
function fakeWpCliLogger(): object
{
    return new class {
        /** @var list<string> */
        public array $errors = [];

        public function error(string $message): void
        {
            $this->errors[] = $message;
        }

        public function success(string $message): string
        {
            return 'Success: ' . $message;
        }
    };
}

/**
 * The stack `debug_backtrace()` gives inside the logger's `error()`.
 *
 * @return array<int, array<string, mixed>>
 */
function wpCliErrorTrace(
    mixed $argument,
    string $callerClass = 'WP_CLI\\Runner',
    string $callerFunction = 'run_command',
): array {
    return [
        ['class' => WpCliLogger::class, 'function' => 'error', 'args' => ['Exception: message']],
        ['class' => 'WP_CLI', 'function' => 'error', 'args' => [$argument]],
        ['class' => $callerClass, 'function' => $callerFunction, 'args' => []],
    ];
}

describe('WpCliLogger', function () {
    beforeEach(function () {
        wp_stub_reset();
        $this->directory = errorLogDirectory();
        $this->log = new ErrorLog($this->directory);
        $this->recorder = testErrorRecorder($this->directory);
        $this->recorder->start();
        $this->reporting = testReporting($this->recorder);
        $this->inner = fakeWpCliLogger();
        ReportLog::$reports = [];
    });

    afterEach(function () {
        $this->recorder->stop();
        WP_CLI::set_logger(null);
        removeErrorLogDirectory($this->directory);
        ReportLog::$reports = [];
        tearDownTestContainer();
    });

    it('finds the exception that WP_CLI\\Runner::run_command() caught', function () {
        $exception = new RuntimeException('Thrown by a command');

        expect(WpCliLogger::caughtByRunner(wpCliErrorTrace($exception)))->toBe($exception);
    });

    it('finds nothing in a message, or in an exception a command passed to WP_CLI::error() itself', function () {
        $exception = new RuntimeException('Handled by the command');

        expect(WpCliLogger::caughtByRunner(wpCliErrorTrace('A message')))->toBeNull();
        expect(WpCliLogger::caughtByRunner(wpCliErrorTrace(
            $exception,
            'App\\Console\\ImportCommand',
            '__invoke',
        )))->toBeNull();
        expect(WpCliLogger::caughtByRunner([]))->toBeNull();
    });

    it('prints the error with the logger it replaces, and reports nothing outside the runner', function () {
        $logger = new WpCliLogger($this->inner, $this->reporting);

        $logger->error('Not an exception');

        expect($this->inner->errors)->toBe(['Not an exception']);
        expect($this->log->entries())->toBe([]);
        expect(ReportLog::$reports)->toBe([]);
    });

    it('reports the exception that the runner caught, with the source wp-cli, then prints it', function () {
        require_once dirname(__DIR__, 2) . '/Fixtures/WpCliRunner.php';
        WP_CLI::set_logger(new WpCliLogger($this->inner, $this->reporting));

        new WP_CLI\Runner()->run_command(new RuntimeException('Thrown by a command'));

        expect(array_column(ReportLog::$reports, 'context'))->toBe([
            ['source' => 'wp-cli'],
            ['source' => 'wp-cli'],
            ['source' => 'wp-cli'],
        ]);
        expect($this->log->entries()[0]['handled'])->toBeTrue();
        expect($this->log->entries()[0]['source'])->toBe('wp-cli');
        expect($this->inner->errors)->toBe(['RuntimeException: Thrown by a command']);
    });

    it('gives every other call to the logger it replaces', function () {
        $logger = new WpCliLogger($this->inner, $this->reporting);

        expect($logger->success('Done'))->toBe('Success: Done');
    });

    it('replaces the current WP-CLI logger once', function () {
        WP_CLI::set_logger($this->inner);

        WpCliLogger::install($this->reporting);
        $installed = WP_CLI::get_logger();
        WpCliLogger::install($this->reporting);

        expect($installed)->toBeInstanceOf(WpCliLogger::class);
        expect(WP_CLI::get_logger())->toBe($installed);
    });

    it('does nothing when WP-CLI has no logger', function () {
        WpCliLogger::install($this->reporting);

        expect(WP_CLI::get_logger())->toBeNull();
    });
});
