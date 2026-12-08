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

## Properties

| Property              | Type         | Default | Description                                                                                                                                                 |
| --------------------- | ------------ | ------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `recordErrors`        | `bool\|null` | `null`  | Write errors to the log `wp foehn errors` reads. `null` records them in the `local` and `development` environments                                          |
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

`recordErrors` decides when uncaught exceptions, fatal errors and the warnings of the theme are written to the log `wp foehn errors` reads. `null`, the default, records them when the environment is `local` or `development`; `recordsErrors()` gives the answer. See [The error log](/guide/troubleshooting#the-error-log).

### Browser Errors

`recordBrowserErrors` decides when the pages print the browser error collector, and when the site registers its endpoint, `POST /wp-json/foehn/v1/browser-errors`. `null`, the default, turns them on when the environment is `local`, `development` or `staging`, where the built assets run; `recordsBrowserErrors()` gives the answer. Production is off unless a project sets `true`: any visitor can post to the endpoint. See [Browser errors](/guide/troubleshooting#browser-errors).

## Related

- [TraceConfig](./trace-config)
- [Guide: Troubleshooting](/guide/troubleshooting)
