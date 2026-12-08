<?php

declare(strict_types=1);

namespace App\Reporters;

use Studiometa\Foehn\Integrations\OpenTelemetry\OpenTelemetryReporter;

/**
 * The class of one line that turns the OpenTelemetry adapter on. `ReportingTest` copies
 * it into `theme/app/Reporters/`. The starter does not install open-telemetry/api.
 */
final class SmokeOpenTelemetry extends OpenTelemetryReporter {}
