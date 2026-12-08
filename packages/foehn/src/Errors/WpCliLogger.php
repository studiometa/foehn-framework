<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Errors;

use Throwable;
use WP_CLI;

/**
 * The WP-CLI logger, with the exceptions WP-CLI catches around a command given to
 * `Reporting`: to the reporters, and to the error recorder when it runs.
 *
 * WP-CLI 3 catches each `Exception` that a command throws, the callbacks of
 * `wp cron event run` included, and calls `WP_CLI::error($exception)`. The exception
 * is not uncaught, so PHP's exception handler never sees it. WP-CLI has no hook there:
 * `WP_CLI::error()` only gives the logger a message. This logger reads the exception
 * from the arguments of that call, when the call comes from `WP_CLI\Runner::run_command()`,
 * reports it with the source `wp-cli`, and then lets the logger it replaces print the
 * message.
 *
 * An exception that a command catches and passes to `WP_CLI::error()` itself is not
 * reported: the command handled it. An `Error` is not caught by WP-CLI, and reaches
 * PHP's exception handler as before.
 *
 * Every other call goes to the logger it replaces.
 */
final class WpCliLogger
{
    /**
     * @param \WP_CLI\Loggers\Base $logger The logger it replaces
     */
    public function __construct(
        private readonly object $logger,
        private readonly Reporting $reporting,
    ) {}

    /**
     * Put this logger in front of the current WP-CLI logger. Calling it again does nothing.
     */
    public static function install(Reporting $reporting): void
    {
        // Null before WP-CLI starts its logger; the theme boots after that under WP-CLI.
        /** @var object|null $logger */
        $logger = WP_CLI::get_logger();

        if ($logger === null || $logger instanceof self) {
            return;
        }

        WP_CLI::set_logger(new self($logger, $reporting));
    }

    /**
     * Write an error message, prefixed with "Error: ".
     */
    public function error(string $message): void
    {
        // This method, `WP_CLI::error()`, and the method that called it.
        $exception = self::caughtByRunner(debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3));

        if ($exception !== null) {
            $this->reporting->report($exception, ['source' => 'wp-cli']);
        }

        $this->logger->error($message);
    }

    /**
     * The exception that `WP_CLI\Runner::run_command()` caught and gave to
     * `WP_CLI::error()`, if the stack is that call.
     *
     * @param array<int, array<string, mixed>> $trace What `debug_backtrace()` gives inside `error()`
     */
    public static function caughtByRunner(array $trace): ?Throwable
    {
        $error = $trace[1] ?? [];
        $caller = $trace[2] ?? [];
        $argument = is_array($error['args'] ?? null) ? $error['args'][0] ?? null : null;

        if (
            ($error['class'] ?? null) !== 'WP_CLI'
            || ($error['function'] ?? null) !== 'error'
            || ($caller['class'] ?? null) !== 'WP_CLI\\Runner'
            || ($caller['function'] ?? null) !== 'run_command'
            || !$argument instanceof Throwable
        ) {
            return null;
        }

        return $argument;
    }

    /**
     * @param array<int, mixed> $arguments
     */
    public function __call(string $name, array $arguments): mixed
    {
        return $this->logger->{$name}(...$arguments);
    }
}
