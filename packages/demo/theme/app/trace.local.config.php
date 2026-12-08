<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\TraceConfig;

// Requests are traced in `local` by default. The value is written out to show where to
// turn it on elsewhere, for example for a day in a `trace.staging.config.php`. Read the
// traces with `wp foehn trace`.
return new TraceConfig(traceRequests: true);
