<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Console;

use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Translate\Run\Output;

/**
 * The output of a command: the WP-CLI console.
 */
final readonly class CliOutput implements Output
{
    public function __construct(
        private WpCli $cli,
    ) {}

    public function log(string $message): void
    {
        $this->cli->log($message);
    }

    public function warning(string $message): void
    {
        $this->cli->warning($message);
    }
}
