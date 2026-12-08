<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Logging;

use Psr\Log\LoggerInterface;

/**
 * The default logger of Føhn: it writes `[foehn] {message}` to `error_log()`.
 *
 * The level and the context do not change the line. A project that wants them gives its
 * own logger in `app/logger.config.php` (see `LoggerConfig`).
 *
 * ## Why the parameters have no type
 *
 * A WordPress plugin installed as a zip can bundle its own copy of `psr/log` v1 or v2
 * without a prefix. When its autoloader loads `Psr\Log\LoggerInterface` first, this
 * class implements that version. A method with no type on `$level` and `$message` and
 * the `void` return type is compatible with v1, v2 and v3: a wider parameter type and
 * an added return type are allowed. So this class declares each method itself, and
 * does not use `LoggerTrait` or `AbstractLogger`, whose v3 types break with v1.
 */
final class ErrorLogLogger implements LoggerInterface
{
    public function emergency($message, array $context = []): void
    {
        $this->log('emergency', $message, $context);
    }

    public function alert($message, array $context = []): void
    {
        $this->log('alert', $message, $context);
    }

    public function critical($message, array $context = []): void
    {
        $this->log('critical', $message, $context);
    }

    public function error($message, array $context = []): void
    {
        $this->log('error', $message, $context);
    }

    public function warning($message, array $context = []): void
    {
        $this->log('warning', $message, $context);
    }

    public function notice($message, array $context = []): void
    {
        $this->log('notice', $message, $context);
    }

    public function info($message, array $context = []): void
    {
        $this->log('info', $message, $context);
    }

    public function debug($message, array $context = []): void
    {
        $this->log('debug', $message, $context);
    }

    public function log($level, $message, array $context = []): void
    {
        error_log('[foehn] ' . $message);
    }
}
