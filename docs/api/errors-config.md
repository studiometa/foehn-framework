# ErrorsConfig

Configuration of the error logs that `wp foehn errors` reads. Write it in `app/errors.config.php`.

## Signature

```php
<?php

namespace Studiometa\Foehn\Config;

final readonly class ErrorsConfig
{
    public function __construct(
        public ?bool $recordErrors = null,
        public ?bool $recordBrowserErrors = null,
    );

    public function recordsErrors(): bool;
    public function recordsBrowserErrors(): bool;
}
```

## Constructor parameters

| Parameter             | Type         | Default | Description                                                                                                                                                 |
| --------------------- | ------------ | ------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `recordErrors`        | `bool\|null` | `null`  | Write errors and handled exceptions to the log `wp foehn errors` reads. `null` records them in the `local` and `development` environments                   |
| `recordBrowserErrors` | `bool\|null` | `null`  | Print the browser error collector in the pages and accept its reports for `wp foehn errors --browser`. `null` is on in `local`, `development` and `staging` |

## Usage

```php
<?php
// app/errors.config.php

use Studiometa\Foehn\Config\ErrorsConfig;

return new ErrorsConfig(recordBrowserErrors: true);
```

A file for one environment, such as `errors.staging.config.php`, replaces `ErrorsConfig` in that environment and changes no other config.

### Error Log

`recordErrors` decides when errors are written to the log `wp foehn errors` reads: uncaught exceptions, fatal errors, the warnings of the theme, and the handled exceptions. A handled exception is one that code gives to `report()`, that WP-CLI catches around a command, or that a job or a cron throws. Its entry has `handled: true` and a `source` (`report`, `wp-cli`, `job` or `cron`). `null`, the default, records them when the environment is `local` or `development`; `recordsErrors()` gives the answer. See [The error log](/guide/troubleshooting#the-error-log).

`recordErrors` does not decide what the [reporters](./exception-reporter) get: they get the handled exceptions in each environment. See [Error Reporting](/guide/error-reporting).

### Browser Errors

`recordBrowserErrors` decides when the pages print the browser error collector, and when the site registers its endpoint, `POST /wp-json/foehn/v1/browser-errors`. `null`, the default, turns them on when the environment is `local`, `development` or `staging`, where the built assets run; `recordsBrowserErrors()` gives the answer. Production is off unless a project sets `true`: any visitor can post to the endpoint. See [Browser errors](/guide/browser-errors).

## Related

- [TraceConfig](./trace-config)
- [Guide: Problems and Errors](/guide/troubleshooting)
- [Guide: Error Reporting](/guide/error-reporting)
- [Guide: Browser Errors](/guide/browser-errors)
