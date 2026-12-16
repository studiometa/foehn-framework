<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Console;

use WP_CLI;

/**
 * Helper class for WP-CLI output and interaction.
 *
 * Wraps WP_CLI static methods for easier testing and dependency injection.
 */
final class WpCli
{
    /**
     * Check if WP-CLI is available.
     */
    public static function isAvailable(): bool
    {
        return defined('WP_CLI') && \WP_CLI && class_exists(WP_CLI::class);
    }

    /**
     * Display an informational message.
     */
    public function log(string $message): void
    {
        WP_CLI::log($message);
    }

    /**
     * Write a line to standard error.
     *
     * For a command whose standard output is data, such as `db:export -`:
     * `log()` and `success()` write to standard output.
     */
    public function stderr(string $message): void
    {
        fwrite(STDERR, $message . PHP_EOL);
    }

    /**
     * Display a success message.
     */
    public function success(string $message): void
    {
        WP_CLI::success($message);
    }

    /**
     * Display an error message and exit.
     */
    public function error(string $message, bool $exit = true): void
    {
        WP_CLI::error($message, $exit);
    }

    /**
     * End the process with an exit status of your own.
     *
     * `error()` always exits `1`, so a command that has to distinguish "the thing you
     * asked about is wrong" from "this check could not run at all" cannot express the
     * second one through it. Print the message with `error(exit: false)` first: this
     * only carries the status.
     */
    public function halt(int $status): void
    {
        WP_CLI::halt($status);
    }

    /**
     * Run a WP-CLI command in this process, such as `core update-db`.
     *
     * A command that fails ends the process with its error, as `error()` does.
     */
    public function runcommand(string $command): void
    {
        WP_CLI::runcommand($command, ['launch' => false, 'exit_error' => true]);
    }

    /**
     * Display a warning message.
     */
    public function warning(string $message): void
    {
        WP_CLI::warning($message);
    }

    /**
     * Display a line of text.
     */
    public function line(string $message = ''): void
    {
        WP_CLI::line($message);
    }

    /**
     * Colorize a string for output.
     */
    public function colorize(string $string): string
    {
        return WP_CLI::colorize($string);
    }

    /**
     * Ask for confirmation.
     *
     * @param string $question Question to ask
     * @param array<string, mixed> $assocArgs Arguments that may contain --yes flag
     */
    public function confirm(string $question, array $assocArgs = []): bool
    {
        if (($assocArgs['yes'] ?? null) !== null || ($assocArgs['y'] ?? null) !== null) {
            return true;
        }

        WP_CLI::confirm($question);

        return true;
    }

    /**
     * Display a formatted table.
     *
     * @param array<int, array<string, mixed>> $items Items to display
     * @param array<int, string> $fields Fields to display
     * @param string $format A format of WP-CLI: `table`, `json`, `csv`, `yaml` or `count`.
     */
    public function table(array $items, array $fields, string $format = 'table'): void
    {
        WP_CLI\Utils\format_items($format, $items, $fields);
    }

    /**
     * Run a system command with a spinner.
     *
     * @param string $label Label to display
     * @param callable $callback Callback to execute
     */
    public function withSpinner(string $label, callable $callback): mixed
    {
        $this->log($label . '...');
        $result = $callback();
        $this->success('Done!');

        return $result;
    }

    /**
     * Get the path relative to the theme/plugin root.
     */
    public function getRelativePath(string $absolutePath): string
    {
        $root = defined('STYLESHEETPATH') ? \STYLESHEETPATH : getcwd();

        if (str_starts_with($absolutePath, (string) $root)) {
            return ltrim(substr($absolutePath, strlen((string) $root)), '/');
        }

        return $absolutePath;
    }
}
