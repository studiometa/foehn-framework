# TraceConfig

Configuration of the request traces that `wp foehn trace` reads. Write it in `app/trace.config.php`.

## Signature

```php
<?php

namespace Studiometa\Foehn\Config;

final readonly class TraceConfig
{
    public const string TRACE_REQUESTS_VARIABLE = 'FOEHN_TRACE_REQUESTS';

    public function __construct(
        public ?bool $traceRequests = null,
    );

    public function tracesRequests(): bool;
}
```

## Constructor parameters

| Parameter       | Type         | Default | Description                                                                                                                                      |
| --------------- | ------------ | ------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| `traceRequests` | `bool\|null` | `null`  | Store a trace of each front-end request for `wp foehn trace`. `null` reads `FOEHN_TRACE_REQUESTS`, then traces them in `local` and `development` |

## Usage

To trace the requests of a staging site, write a file for that environment:

```php
<?php
// app/trace.staging.config.php

use Studiometa\Foehn\Config\TraceConfig;

return new TraceConfig(traceRequests: true);
```

`traceRequests` decides when each front-end request sends its id in the `X-Foehn-Trace` header and stores what it ran for `wp foehn trace`. `tracesRequests()` gives the answer, in this order:

1. `traceRequests`, when the config sets it.
2. The `FOEHN_TRACE_REQUESTS` environment variable: `1`, `true`, `on` or `yes` traces, `0`, `false`, `off` or `no` does not. An empty or other value is not read.
3. The environment: on in `local` and `development`, off in the other environments.

A request signed with the `X-Foehn-Smoke` header is traced in any case. See [Signed requests](/guide/request-trace#signed-requests).

## Related

- [ErrorsConfig](./errors-config)
- [Guide: Request Trace](/guide/request-trace)
