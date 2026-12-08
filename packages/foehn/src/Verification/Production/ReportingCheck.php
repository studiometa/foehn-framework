<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Verification\Production;

use Studiometa\Foehn\Integrations\OpenTelemetry\OpenTelemetryReporter;
use Studiometa\Foehn\Integrations\Sentry\SentryReporter;
use Studiometa\Foehn\Verification\VerificationResult;

/**
 * The reporters of the site send to a backend that is configured.
 *
 * A reporter that sends nothing is silent by nature: `report()` returns, the job fails
 * in Action Scheduler, and nobody sees the exception. The Sentry and OpenTelemetry
 * adapters do nothing when their SDK has no client or no provider, on purpose, so that
 * a missing DSN never breaks a request. This check is where that silence is found.
 *
 * - It fails when a discovered Sentry adapter has no Sentry client with a DSN, or a
 *   discovered OpenTelemetry adapter has no SDK (the tracer provider is the no-op one).
 * - It warns when the site has no error reporting at all: no reporter, and no Sentry
 *   client that wp-sentry or `\Sentry\init()` started. A warning does not fail the
 *   profile: a new project sees it until it adds a reporter.
 * - Another reporter passes. The check cannot know where a project reporter sends.
 *
 * The check runs under WP-CLI, so it sees the SDK as the CLI starts it. The `OTEL_*`
 * variables must be in the environment of the CLI too, not only in the environment of
 * PHP-FPM.
 */
final readonly class ReportingCheck implements Check
{
    public const NAME = 'error-reporting';

    /**
     * @param list<string> $reporters The class names of the discovered reporters
     * @param bool $sentryClient Whether the current Sentry hub has a client with a DSN
     * @param bool $openTelemetrySdk Whether the OpenTelemetry tracer provider is not the no-op one
     */
    public function __construct(
        private array $reporters,
        private bool $sentryClient,
        private bool $openTelemetrySdk,
    ) {}

    public function run(): array
    {
        $sentry = array_values(array_filter($this->reporters, static fn(string $class): bool => is_a(
            $class,
            SentryReporter::class,
            true,
        )));
        $openTelemetry = array_values(array_filter($this->reporters, static fn(string $class): bool => is_a(
            $class,
            OpenTelemetryReporter::class,
            true,
        )));

        $details = [
            'reporters' => $this->reporters,
            'sentry_client' => $this->sentryClient,
            'opentelemetry_sdk' => $this->openTelemetrySdk,
        ];

        $problems = [];

        if ($sentry !== [] && !$this->sentryClient) {
            $problems[] = sprintf('%s has no Sentry client with a DSN: start the SDK with wp-sentry or \Sentry\init()', implode(
                ', ',
                $sentry,
            ));
        }

        if ($openTelemetry !== [] && !$this->openTelemetrySdk) {
            $problems[] = sprintf('%s has no OpenTelemetry SDK: set the OTEL_* variables for PHP-FPM and for the CLI', implode(
                ', ',
                $openTelemetry,
            ));
        }

        if ($problems !== []) {
            return [VerificationResult::fail(
                self::NAME,
                implode('. ', $problems) . '. The reporter sends nothing.',
                $details,
            )];
        }

        if ($this->reporters === [] && !$this->sentryClient) {
            return [VerificationResult::warn(
                self::NAME,
                'The site has no error reporting: no reporter, and no Sentry client. '
                . 'Caught exceptions and job failures go nowhere.',
                $details,
            )];
        }

        if ($this->reporters === []) {
            return [VerificationResult::pass(
                self::NAME,
                'No reporter, but a Sentry client gets the uncaught exceptions.',
                $details,
            )];
        }

        return [VerificationResult::pass(
            self::NAME,
            sprintf(
                '%d reporter%s, and each Sentry or OpenTelemetry adapter has its backend.',
                count($this->reporters),
                count($this->reporters) === 1 ? '' : 's',
            ),
            $details,
        )];
    }
}
