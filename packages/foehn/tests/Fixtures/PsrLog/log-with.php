<?php

declare(strict_types=1);

// Run in its own PHP process by `ErrorLogLoggerTest`: load one version of
// `Psr\Log\LoggerInterface` first, as a plugin that bundles it would, then load
// `ErrorLogLogger` and log one message of each level.
//
// Usage: php log-with.php <1|2|3> <error log file>

require __DIR__ . '/LoggerInterfaceV' . $argv[1] . '.php';
require dirname(__DIR__, 3) . '/src/Logging/ErrorLogLogger.php';

ini_set('error_log', $argv[2]);

$logger = new Studiometa\Foehn\Logging\ErrorLogLogger();

foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'] as $level) {
    $logger->{$level}($level . ' message');
}

$logger->log('warning', 'log message');
