<?php

declare(strict_types=1);

namespace App\Reporters;

use Studiometa\Foehn\Integrations\Sentry\SentryReporter;

/**
 * The class of one line that turns the Sentry adapter on. `ReportingTest` copies it
 * into `theme/app/Reporters/`. The starter does not install sentry/sentry.
 */
final class SmokeSentry extends SentryReporter {}
