<?php

declare(strict_types=1);

namespace Demo\Reporters;

use Studiometa\Foehn\Integrations\Sentry\SentryReporter;

/**
 * Sends the reported exceptions to Sentry, through the SDK that wp-sentry or
 * `\Sentry\init()` starts.
 *
 * The demo has no Sentry project, so nothing starts the SDK: the Sentry hub has no
 * client, and this reporter does nothing. `LogReporter` stays, so that the reported
 * exceptions of the demo still go somewhere. A project with a DSN starts the SDK in
 * `config/wordpress.<environment>.config.php` and keeps only this class.
 */
final class Sentry extends SentryReporter {}
