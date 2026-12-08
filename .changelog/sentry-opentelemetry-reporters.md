### Added

- `SentryReporter` and `OpenTelemetryReporter` in `Studiometa\Foehn\Integrations`: a project sends its reported exceptions to Sentry or OpenTelemetry with a class of one line in `app/`, for example `final class Sentry extends SentryReporter {}`. They use the SDK that wp-sentry, `\Sentry\init()` or the OpenTelemetry autoloader starts, and do nothing without it. Install `sentry/sentry` or `open-telemetry/api` yourself: Føhn only suggests them.
