# ErrorsConfig

Configuration of the error logs that `wp foehn errors` reads. Write it in `app/errors.config.php`.

## Signature

```php
<?php

namespace Studiometa\Foehn\Config;

final readonly class ErrorsConfig
{
    public const string RECORD_ERRORS_VARIABLE = 'FOEHN_RECORD_ERRORS';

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
| `recordErrors`        | `bool\|null` | `null`  | Write errors and handled exceptions to the log `wp foehn errors` reads. `null` reads `FOEHN_RECORD_ERRORS`, then records them in `local` and `development`  |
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

`recordErrors` decides when errors are written to the log `wp foehn errors` reads: uncaught exceptions, fatal errors, the warnings of the theme, and the handled exceptions. A handled exception is one that code gives to `report()`, that WP-CLI catches around a command, or that a job or a cron throws. Its entry has `handled: true` and a `source` (`report`, `wp-cli`, `job` or `cron`). `recordsErrors()` gives the answer, in this order:

1. `recordErrors`, when the config sets it.
2. The `FOEHN_RECORD_ERRORS` environment variable: `1`, `true`, `on` or `yes` records, `0`, `false`, `off` or `no` does not. An empty or other value is not read.
3. The environment: on in `local` and `development`, off in the other environments.

So an operator can turn recording on in production with a variable, with no deploy:

```sh
FOEHN_RECORD_ERRORS=1
```

Give the variable to PHP-FPM and to WP-CLI. A request signed with the `X-Foehn-Smoke` header records its errors in any case, even when `recordsErrors()` is false. See [Signed requests](/guide/request-trace#signed-requests).

The log is a file outside the web root, one JSON line per error, with the OpenTelemetry field names. See [The error log](/guide/troubleshooting#the-error-log) and [Collect the error log](/guide/error-log-collection).

`recordErrors` does not decide what the [reporters](./exception-reporter) get: they get the handled exceptions in each environment. See [Error Reporting](/guide/error-reporting).

### Browser Errors

`recordBrowserErrors` decides when the pages print the browser error collector, and when the site registers its endpoint, `POST /wp-json/foehn/v1/browser-errors`. `null`, the default, turns them on when the environment is `local`, `development` or `staging`, where the built assets run; `recordsBrowserErrors()` gives the answer. Production is off unless a project sets `true`: any visitor can post to the endpoint. See [Browser errors](/guide/browser-errors).

## Related

- [TraceConfig](./trace-config)
- [Guide: Problems and Errors](/guide/troubleshooting)
- [Guide: Error Reporting](/guide/error-reporting)
- [Guide: Collect the Error Log](/guide/error-log-collection)
- [Guide: Browser Errors](/guide/browser-errors)
