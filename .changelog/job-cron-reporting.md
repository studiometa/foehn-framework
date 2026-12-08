### Added

- The reporters get the exceptions of `#[AsJob]` handlers and `#[AsCron]` classes, with `source: job` or `cron`, `job.class`, `job.hook`, `job.group` and the `action_id` of Action Scheduler. They get the original exception, not the wrapper of Action Scheduler, and Action Scheduler still marks the action failed. When the error recorder runs, `wp foehn errors` shows the exception as `exception, handled (job)` or `handled (cron)`. See [Error Reporting](https://studiometa.github.io/foehn-framework/guide/error-reporting#job-and-cron-failures).

### Changed

- Jobs and crons run through the named methods `Studiometa\Foehn\Jobs\JobRunner::runJob()` and `runCron()`, which Føhn registers with `add_action()` in place of closures. An OpenTelemetry hook on these methods watches each run.
