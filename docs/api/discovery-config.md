# DiscoveryConfig

Configuration of the discovery cache. Write it in `app/discovery.config.php`.

## Signature

```php
<?php

namespace Studiometa\Foehn\Config;

use Tempest\Discovery\DiscoveryCacheStrategy;

final readonly class DiscoveryConfig
{
    public function __construct(
        public DiscoveryCacheStrategy $cacheStrategy = DiscoveryCacheStrategy::NONE,
        public ?string $cachePath = null,
    );

    public function isCacheEnabled(): bool;
    public function getCachePath(): string;
}
```

## Properties

| Property        | Type                     | Default | Description                                                               |
| --------------- | ------------------------ | ------- | ------------------------------------------------------------------------- |
| `cacheStrategy` | `DiscoveryCacheStrategy` | `NONE`  | Cache strategy for discoveries                                            |
| `cachePath`     | `string\|null`           | `null`  | Custom path for cache files. `null` is `wp-content/cache/foehn/discovery` |

## Usage

```php
<?php
// app/discovery.config.php

use Studiometa\Foehn\Config\DiscoveryConfig;
use Tempest\Discovery\DiscoveryCacheStrategy;

return new DiscoveryConfig(cacheStrategy: DiscoveryCacheStrategy::FULL);
```

To scan the classes on each request in development, turn the cache off in a file for that environment. It changes the discovery cache only:

```php
<?php
// app/discovery.local.config.php

use Studiometa\Foehn\Config\DiscoveryConfig;
use Tempest\Discovery\DiscoveryCacheStrategy;

return new DiscoveryConfig(cacheStrategy: DiscoveryCacheStrategy::NONE);
```

### Strategies

| Strategy  | Value       | Description                           |
| --------- | ----------- | ------------------------------------- |
| `NONE`    | `'none'`    | No caching (default, for development) |
| `FULL`    | `'full'`    | Cache all discoveries (production)    |
| `PARTIAL` | `'partial'` | Cache only vendor discoveries         |

`composer install` clears the cache at the default path. A project that sets `cachePath` owns clearing it.

## Related

- [Guide: Discovery Cache](/guide/discovery-cache)
- [FoehnConfig](./foehn-config)
