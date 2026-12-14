<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\TimberConfig;

// The config file that `SharedTwigEnvironmentTest` copies to
// `theme/app/timber.local.config.php`. Not named `*.config.php` here, so no config
// loader reads it in place.
return new TimberConfig(shareTwigEnvironment: true);
