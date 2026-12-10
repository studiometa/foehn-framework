<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\TimberConfig;

// The config file that `TwigCacheTest` copies to `theme/app/timber.local.config.php`:
// the Twig cache is on in the `local` environment of the smoke site too.
// Not named `*.config.php` here, so no config loader reads it in place.
return new TimberConfig(twigCache: true);
