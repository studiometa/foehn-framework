<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Integrations\Sentry;

use Sentry\EventHint;
use Sentry\ExceptionMechanism;
use Sentry\SentrySdk;
use Sentry\State\Scope;
use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Contracts\ExceptionReporter;
use Throwable;

/**
 * Sends the reported exceptions to Sentry, through the SDK that is already started.
 *
 * A project turns it on with a class of one line in its app directory:
 *
 * ```php
 * final class Sentry extends SentryReporter {}
 * ```
 *
 * It is abstract because Føhn scans its own package too: a concrete class here would
 * turn on in every project.
 *
 * It does not start the SDK and does not read a DSN: wp-sentry or `\Sentry\init()` in
 * `wp-config.php` does that. Without `sentry/sentry`, or before the SDK has a client,
 * it does nothing. The event has the context in a `foehn` context, the tags
 * `foehn.source` and `job.class`, and a mechanism that is handled for `report()` and
 * unhandled for the other sources (`wp-cli`, `job`, `cron`).
 */
abstract class SentryReporter implements ExceptionReporter
{
    public function __construct(FoehnConfig $config)
    {
        if (!static::sdkLoaded() && $config->isDebugEnabled()) {
            trigger_error(
                sprintf('[Foehn] %s reports nothing: sentry/sentry is not installed.', static::class),
                E_USER_NOTICE,
            );
        }
    }

    public function report(Throwable $e, array $context): void
    {
        if (!static::sdkLoaded()) {
            return;
        }

        $hub = SentrySdk::getCurrentHub();

        if ($hub->getClient() === null) {
            return;
        }

        $source = (string) ($context['source'] ?? 'report');

        $hub->withScope(static function (Scope $scope) use ($hub, $e, $context, $source): void {
            $scope->setContext('foehn', $context);
            $scope->setTag('foehn.source', $source);

            if (($context['job.class'] ?? null) !== null) {
                $scope->setTag('job.class', (string) $context['job.class']);
            }

            $hub->captureException($e, EventHint::fromArray([
                'exception' => $e,
                'mechanism' => new ExceptionMechanism(ExceptionMechanism::TYPE_GENERIC, $source === 'report', [
                    'code' => $e->getCode(),
                ]),
            ]));
        });
    }

    /**
     * Whether the Sentry SDK is installed.
     */
    protected static function sdkLoaded(): bool
    {
        return class_exists(SentrySdk::class);
    }
}
