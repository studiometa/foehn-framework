<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\DiscoveryConfig;
use Tempest\Discovery\DiscoveryCacheStrategy;

// Cache every discovery, the framework's and the theme's.
return new DiscoveryConfig(cacheStrategy: DiscoveryCacheStrategy::FULL);
