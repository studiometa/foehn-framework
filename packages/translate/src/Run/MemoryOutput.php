<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Run;

/**
 * An output that keeps its lines, for a job and for tests.
 */
final class MemoryOutput implements Output
{
    /**
     * @var list<string>
     */
    public array $lines = [];

    public function log(string $message): void
    {
        $this->lines[] = $message;
    }

    public function warning(string $message): void
    {
        $this->lines[] = 'Warning: ' . $message;
    }
}
