<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Config;

use Psr\Log\LoggerInterface;

/**
 * Configuration of the PSR-3 logger that Føhn writes its own messages to.
 *
 * ```php
 * // app/logger.config.php
 * use App\Logging\SentryLogger;
 * use Studiometa\Foehn\Config\LoggerConfig;
 *
 * return new LoggerConfig(logger: SentryLogger::class);
 * ```
 */
final readonly class LoggerConfig
{
    public function __construct(
        /**
         * Logger to use, as a class implementing `Psr\Log\LoggerInterface`. The
         * container makes it, so its constructor can ask for services.
         *
         * Null means `ErrorLogLogger`: each message goes to `error_log()` with the
         * `[foehn]` prefix.
         *
         * @var class-string<LoggerInterface>|null
         */
        public ?string $logger = null,
    ) {}
}
