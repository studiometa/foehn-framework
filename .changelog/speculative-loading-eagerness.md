### Added

- `PageCacheConfig::$speculationEagerness` sets how early the browser prefetches a link while the page cache is on, `moderate` by default

### Changed

- The base layer no longer defines `WP_SPECULATIVE_LOADING_DEFAULT_EAGERNESS` in `config/wordpress.production.config.php`: the page cache sets the eagerness itself, and a project can now change it in its page cache configuration
