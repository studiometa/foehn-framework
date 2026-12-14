<?php

/**
 * The `foehn` scenario: the page cache is off.
 *
 * scenario.sh copies this file to theme/app/page-cache.production.config.php.
 * The file named for the environment wins over the starter's page-cache.config.php,
 * which turns the cache on in production.
 */

declare(strict_types=1);

use Studiometa\Foehn\Config\PageCacheConfig;

return new PageCacheConfig(enabled: false);
