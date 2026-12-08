### Added

- The page cache guide explains speculative loading: with the page cache on, define `WP_SPECULATIVE_LOADING_DEFAULT_EAGERNESS` as `moderate` in `config/wordpress.production.config.php`, so the browser prefetches a link when the pointer stays on it. The starter and the demo now do this. A value in `.env` has no effect, because WordPress reads it with `getenv()`.
