<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\TimberConfig;

// Timber builds one Twig environment and reuses it for each render of the request.
// The Twig extensions of the demo (PortfolioExtension) are added at boot, before the
// first render, so the shared environment has them.
return new TimberConfig(shareTwigEnvironment: true);
