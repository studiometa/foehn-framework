<?php

declare(strict_types=1);

namespace Tests\Fixtures\Integrations\Sentry;

use Studiometa\Foehn\Integrations\Sentry\SentryReporter;

/**
 * The Sentry adapter on a site where sentry/sentry is not installed.
 */
final class SentryWithoutSdk extends SentryReporter
{
    protected static function sdkLoaded(): bool
    {
        return false;
    }
}
