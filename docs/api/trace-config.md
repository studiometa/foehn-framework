# TraceConfig

Configuration of the request traces that `wp foehn trace` reads. Write it in `app/trace.config.php`.

## Signature

```php
<?php

namespace Studiometa\Foehn\Config;

final readonly class TraceConfig
{
    public function __construct(
        public ?bool $traceRequests = null,
    );

    public function tracesRequests(): bool;
}
```

## Constructor parameters

| Parameter       | Type         | Default | Description                                                                                                   |
| --------------- | ------------ | ------- | ------------------------------------------------------------------------------------------------------------- |
| `traceRequests` | `bool\|null` | `null`  | Store a trace of each front-end request for `wp foehn trace`. `null` traces them in `local` and `development` |

## Usage

To trace the requests of a staging site, write a file for that environment:

```php
<?php
// app/trace.staging.config.php

use Studiometa\Foehn\Config\TraceConfig;

return new TraceConfig(traceRequests: true);
```

`traceRequests` decides when each front-end request sends its id in the `X-Foehn-Trace` header and stores what it ran for `wp foehn trace`. `null`, the default, traces them when the environment is `local` or `development`; `tracesRequests()` gives the answer.

## Related

- [ErrorsConfig](./errors-config)
- [Guide: Request Trace](/guide/request-trace)
