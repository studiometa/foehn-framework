<?php

declare(strict_types=1);

namespace App\Logging;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * A logger that `LoggerTest` copies into `theme/app/Logging/` for its file.
 *
 * It keeps each message it gets in an option, so the test can read what reached it.
 */
final class SmokeLogger extends AbstractLogger
{
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $records = get_option('foehn_smoke_logs', []);
        $records = is_array($records) ? $records : [];
        $records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];

        update_option('foehn_smoke_logs', $records, false);
    }
}
