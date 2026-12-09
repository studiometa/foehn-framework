<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\ErrorsConfig;

// The config file that `SignedRequestTest` copies to `theme/app/errors.local.config.php`:
// errors are not recorded, as in production by default.
// Not named `*.config.php` here, so no config loader reads it in place.
return new ErrorsConfig(recordErrors: false);
