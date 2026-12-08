<?php

declare(strict_types=1);

use Demo\Logging\LevelLogger;
use Studiometa\Foehn\Config\LoggerConfig;

// The messages of Føhn (a duplicate section, a refused image transform, a section that
// fails to render) go to the PHP log with their level and context.
return new LoggerConfig(logger: LevelLogger::class);
