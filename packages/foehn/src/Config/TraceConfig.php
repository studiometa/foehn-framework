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
    /** The environment variable that turns request tracing on or off, when `traceRequests` is null. */
    public const string TRACE_REQUESTS_VARIABLE = 'FOEHN_TRACE_REQUESTS';

    public function __construct(
        /**
         * Trace front-end requests for `wp foehn trace`.
         * Null reads the `FOEHN_TRACE_REQUESTS` environment variable, and without it
         * traces them when the environment is `local` or `development`.
         */
        public ?bool $traceRequests = null,
    ) {}

    /**
     * Whether every front-end request is traced for `wp foehn trace`.
     *
     * In this order: `traceRequests`, then the `FOEHN_TRACE_REQUESTS` environment
     * variable, then the environment. Off by default outside `local` and `development`:
     * each request then writes a file and sends its id in a response header.
     *
     * A request signed with the `X-Foehn-Smoke` header is traced in any case. See
     * `SignedRequest`.
     */
    public function tracesRequests(): bool
    {
        return (
            $this->traceRequests
            ?? Env::flag(self::TRACE_REQUESTS_VARIABLE)
            ?? in_array(Env::get(), ['local', 'development'], true)
        );
    }
}
