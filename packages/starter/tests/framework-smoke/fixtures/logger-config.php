<?php

declare(strict_types=1);

use App\Logging\SmokeLogger;
use Studiometa\Foehn\Config\LoggerConfig;

// The config file that `LoggerTest` copies to `theme/app/logger.config.php` for its file.
// Not named `*.config.php` here, so no config loader reads it in place.
return new LoggerConfig(logger: SmokeLogger::class);
