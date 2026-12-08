<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Config;

use Studiometa\Foehn\Helpers\Env;

/**
 * Configuration of the request traces that `wp foehn trace` reads.
 *
 * ```php
 * // app/trace.staging.config.php
 * use Studiometa\Foehn\Config\TraceConfig;
 *
 * return new TraceConfig(traceRequests: true);
 * ```
 */
final readonly class TraceConfig
{
    public function __construct(
        /**
         * Trace front-end requests for `wp foehn trace`.
         * Null traces them when the environment is `local` or `development`.
         */
        public ?bool $traceRequests = null,
    ) {}

    /**
     * Whether front-end requests are traced for `wp foehn trace`.
     *
     * Off in production unless a project turns it on: each request then writes a file
     * and sends its id in a response header.
     */
    public function tracesRequests(): bool
    {
        return $this->traceRequests ?? in_array(Env::get(), ['local', 'development'], true);
    }
}
