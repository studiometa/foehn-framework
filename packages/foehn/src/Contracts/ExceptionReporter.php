<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Contracts;

use Throwable;

/**
 * Sends an exception that code caught to an error tracker, such as Sentry or OpenTelemetry.
 *
 * A reporter gets the exceptions that `Studiometa\Foehn\report()` reports and the
 * exceptions that WP-CLI catches around a command. It never gets an uncaught exception,
 * a fatal error or a PHP warning: the error tracker gets those through its own handlers.
 *
 * There is no attribute. Discovery keeps every concrete class that implements this
 * interface, and `Errors\Reporting` resolves each one with the container. An abstract
 * class is not kept, so a package can ship a reporter that a project turns on with a
 * class of one line.
 *
 * A reporter that throws or raises a warning does not stop the request, and the other
 * reporters still run.
 */
interface ExceptionReporter
{
    /**
     * Send the exception.
     *
     * @param array<string, scalar|null> $context Flat: `source` (`report`, `wp-cli`), the
     *     context of the exception (see ProvidesContext) and the context of the caller
     */
    public function report(Throwable $e, array $context): void;
}
