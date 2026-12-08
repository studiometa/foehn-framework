### Added

- `wp foehn verify --profile=production` has an `error-reporting` check. It fails when a `SentryReporter` has no Sentry client with a DSN, or an `OpenTelemetryReporter` has no OpenTelemetry SDK. It warns when the site has no reporter and no Sentry client. Set the `OTEL_*` variables for WP-CLI too, not only for PHP-FPM.

### Changed

- **Breaking:** the verification report has schema `2`. A check can have the status `warn`, which does not fail the report, and the summary counts it as `warned`. A tool that reads the report must accept the new schema. `rector/upgrade.php` does not apply this change, because it changes behavior, not code.
