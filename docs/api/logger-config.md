# LoggerConfig

Configuration of the PSR-3 logger that Føhn writes its own messages to. Write it in `app/logger.config.php`.

## Signature

```php
<?php

namespace Studiometa\Foehn\Config;

final readonly class LoggerConfig
{
    public function __construct(
        /** @var class-string<\Psr\Log\LoggerInterface>|null */
        public ?string $logger = null,
    );
}
```

## Constructor parameters

| Parameter | Type                                  | Default | Description                                                                                              |
| --------- | ------------------------------------- | ------- | -------------------------------------------------------------------------------------------------------- |
| `logger`  | `class-string<LoggerInterface>\|null` | `null`  | A class that implements `Psr\Log\LoggerInterface`. The container makes it. `null` gives `ErrorLogLogger` |

## Usage

```php
<?php
// app/logger.config.php

use App\Logging\AppLogger;
use Studiometa\Foehn\Config\LoggerConfig;

return new LoggerConfig(logger: AppLogger::class);
```

The container binds `Psr\Log\LoggerInterface` to this class, so a constructor that asks for `LoggerInterface` gets the same logger as Føhn.

`null`, the default, binds `Studiometa\Foehn\Logging\ErrorLogLogger`. It writes `[foehn] {message}` to `error_log()`, whatever the level and the context.

The messages that Føhn writes, examples with Monolog and Sentry, and the risk of a plugin that bundles `psr/log` are in [Error Reporting](/guide/error-reporting#logger).

## Related

- [Guide: Error Reporting](/guide/error-reporting#logger)
- [Guide: Configuration](/guide/configuration)
