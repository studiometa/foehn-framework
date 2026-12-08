<?php

declare(strict_types=1);

namespace WP_CLI;

use Throwable;

/**
 * The part of WP-CLI's runner that WpCliLogger reads from the stack: `run_command()`
 * catches the exception of a command and gives it to `WP_CLI::error()`.
 *
 * Loaded by the tests that need it, with require_once: Composer does not map `WP_CLI\`.
 */
final class Runner
{
    public function run_command(Throwable $exception): void
    {
        \WP_CLI::error($exception);
    }
}
