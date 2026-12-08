<?php

declare(strict_types=1);

namespace Demo\Logging;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Writes each message of Føhn to the PHP log with its level and its context, one line
 * each, which `wp foehn log` reads.
 *
 * The default logger of Føhn writes the message only. The demo has no Monolog, so this
 * class shows the seam: `logger.config.php` names it, and the container makes it. A
 * project with Monolog names its Monolog logger the same way, with the Sentry or
 * OpenTelemetry handler.
 */
final class LevelLogger extends AbstractLogger
{
    public function log($level, string|Stringable $message, array $context = []): void
    {
        error_log(sprintf(
            '[demo] [%s] %s %s',
            is_scalar($level) ? (string) $level : 'log',
            (string) $message,
            json_encode($context, JSON_UNESCAPED_SLASHES),
        ));
    }
}
