### Added

- `Config\LoggerConfig` (`app/logger.config.php`) with `logger`: the class of a PSR-3 logger, made by the container. Føhn binds `Psr\Log\LoggerInterface` to it, or to `Logging\ErrorLogLogger`, which writes `[foehn] {message}` to `error_log()` as before. See [Error Reporting](https://studiometa.github.io/foehn-framework/guide/error-reporting#logger).

### Changed

- The duplicate section warning and the refused image transform (with `WP_DEBUG` on) go to the PSR-3 logger. A section that fails to render goes to `report()` with the `sections` context, and to the logger. The page cache drop-in keeps `error_log()`, because it runs before the container. With the default logger, the lines in the PHP log do not change.

### Dependencies

- `studiometa/foehn` requires `psr/log` `^3`.
