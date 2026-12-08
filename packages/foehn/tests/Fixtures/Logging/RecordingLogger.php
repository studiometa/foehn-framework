<?php

declare(strict_types=1);

namespace Tests\Fixtures\Logging;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * A logger that keeps what it gets, as a project logger would.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, message: string, context: array<array-key, mixed>}> */
    public array $records = [];

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
    }
}
