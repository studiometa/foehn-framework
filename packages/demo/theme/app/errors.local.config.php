<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\ErrorsConfig;

// Errors are recorded in `local` by default. The value is written out to show where to
// turn it on elsewhere, for example for a day in an `errors.staging.config.php`. Read
// the log with `wp foehn errors`. This file replaces errors.config.php in `local`, where
// the browser errors are on by default.
return new ErrorsConfig(recordErrors: true);
