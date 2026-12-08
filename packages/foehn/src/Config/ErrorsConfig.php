<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Config;

use Studiometa\Foehn\Helpers\Env;

/**
 * Configuration of the error logs that `wp foehn errors` reads.
 *
 * ```php
 * // app/errors.config.php
 * use Studiometa\Foehn\Config\ErrorsConfig;
 *
 * return new ErrorsConfig(recordBrowserErrors: true);
 * ```
 */
final readonly class ErrorsConfig
{
    public function __construct(
        /**
         * Record errors to the log `wp foehn errors` reads.
         * Null records them when the environment is `local` or `development`.
         */
        public ?bool $recordErrors = null,

        /**
         * Print the browser error collector in the pages, and accept its reports for
         * `wp foehn errors --browser`.
         * Null records them when the environment is `local`, `development` or `staging`.
         */
        public ?bool $recordBrowserErrors = null,
    ) {}

    /**
     * Whether errors are recorded to the log `wp foehn errors` reads.
     *
     * Off in production unless a project turns it on: an entry holds paths, messages
     * and URLs, and writing it costs a file write per error.
     */
    public function recordsErrors(): bool
    {
        return $this->recordErrors ?? in_array(Env::get(), ['local', 'development'], true);
    }

    /**
     * Whether the pages print the browser error collector and the site accepts its
     * reports, for `wp foehn errors --browser`.
     *
     * On in staging too, where the built assets run and the Vite dev server does not.
     * Off in production unless a project turns it on: any visitor can post a report.
     */
    public function recordsBrowserErrors(): bool
    {
        return $this->recordBrowserErrors ?? in_array(Env::get(), ['local', 'development', 'staging'], true);
    }
}
