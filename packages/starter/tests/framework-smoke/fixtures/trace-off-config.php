<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\TraceConfig;

// The config file that `SignedRequestTest` copies to `theme/app/trace.local.config.php`:
// requests are not traced, as in production by default.
// Not named `*.config.php` here, so no config loader reads it in place.
return new TraceConfig(traceRequests: false);
