<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Run;

/**
 * Where a run says what it does: the console for a command, nowhere for a job.
 */
interface Output
{
    public function log(string $message): void;

    public function warning(string $message): void;
}
