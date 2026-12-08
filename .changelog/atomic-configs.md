### Changed

- **Breaking:** `FoehnConfig` keeps `debug`, `hooks` and `cliNamespace` only. The other values move to config classes of their own, each in its own file in `app/`. A file for one environment, such as `trace.staging.config.php`, now changes that config only, so a `foehn.local.config.php` no longer copies every value of `foehn.config.php`. Move each value of `app/foehn.config.php` and of its environment files to the new file:

  | Old `FoehnConfig` parameter             | New class and parameter                     | New file                       |
  | --------------------------------------- | ------------------------------------------- | ------------------------------ |
  | `discoveryCacheStrategy`                | `DiscoveryConfig::$cacheStrategy`           | `discovery.config.php`         |
  | `discoveryCachePath`                    | `DiscoveryConfig::$cachePath`               | `discovery.config.php`         |
  | `imageTransformer`                      | `ImageConfig::$transformer`                 | `image.config.php`             |
  | `recordErrors`                          | `ErrorsConfig::$recordErrors`               | `errors.config.php`            |
  | `recordBrowserErrors`                   | `ErrorsConfig::$recordBrowserErrors`        | `errors.config.php`            |
  | `traceRequests`                         | `TraceConfig::$traceRequests`               | `trace.config.php`             |
  | `blockPublicationOnAccessibilityIssues` | `PrepublishChecksConfig::$blockPublication` | `prepublish-checks.config.php` |

  The methods move with them: `isDiscoveryCacheEnabled()` and `getDiscoveryCachePath()` are `DiscoveryConfig::isCacheEnabled()` and `getCachePath()`, and `recordsErrors()`, `recordsBrowserErrors()` and `tracesRequests()` are on `ErrorsConfig` and `TraceConfig`. A class that read one of these values from `FoehnConfig` injects the new config. `rector/upgrade.php` applies part of this change: it moves a read on a config from the container to the new config, for example `Kernel::get(FoehnConfig::class)->recordErrors` to `Kernel::get(ErrorsConfig::class)->recordErrors`, also with `$kernel->getFoehnConfig()`, `$kernel->get()` and `Tempest\Container\get()`. Move the arguments of `new FoehnConfig()` to the new files, and change a read on an injected `FoehnConfig` or on a variable, by hand.

- **Breaking:** `Kernel::boot()` takes the app path only. Remove the configuration array, and write its values in the config files of the table above (`discovery_cache` and `discovery_cache_path` in `discovery.config.php`, `image_transformer` in `image.config.php`, `record_errors` and `record_browser_errors` in `errors.config.php`, `trace_requests` in `trace.config.php`, `block_publication_on_accessibility_issues` in `prepublish-checks.config.php`, `hooks`, `debug` and `cli_namespace` in `foehn.config.php`). `debug` no longer follows `WP_DEBUG` when it is not set: write `debug: WP_DEBUG` in `foehn.config.php`. `rector/upgrade.php` does not apply this change, because it must write new files.

### Removed

- **Breaking:** `FoehnConfig::fromArray()`. Write each value in its config file, as for the array of `Kernel::boot()`. `rector/upgrade.php` does not apply this change, because it must write new files.
- **Breaking:** `Kernel::getFoehnConfig()`. Get each config from the container, for example with constructor injection of `DiscoveryConfig`, or with `Kernel::get(FoehnConfig::class)`. `rector/upgrade.php` applies this change: `$kernel->getFoehnConfig()` becomes `$kernel->get(FoehnConfig::class)`.
