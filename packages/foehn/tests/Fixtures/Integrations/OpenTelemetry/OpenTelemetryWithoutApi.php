<?php

declare(strict_types=1);

namespace Tests\Fixtures\Integrations\OpenTelemetry;

use Studiometa\Foehn\Integrations\OpenTelemetry\OpenTelemetryReporter;

/**
 * The OpenTelemetry adapter on a site where open-telemetry/api is not installed.
 */
final class OpenTelemetryWithoutApi extends OpenTelemetryReporter
{
    protected static function apiLoaded(): bool
    {
        return false;
    }
}
