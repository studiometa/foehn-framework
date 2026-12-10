<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * Error reporting, against a real WordPress.
 *
 * The unit suite proves what `Reporting` does with fixture reporters. What only a real
 * site can show is that discovery finds a reporter in `theme/app/Reporters/`, that
 * `report()` reaches it, that an exception WP-CLI catches around a command reaches it in
 * production, where the error recorder is off, and that the exception of a job or a cron
 * that Action Scheduler runs reaches it. It also shows that a class of one line that
 * extends a Sentry or OpenTelemetry adapter is discovered, and does nothing on a site
 * without the SDK, and that a cron with `monitor` is discovered with its slug and its
 * schedule, and runs as before without the SDK. The starter ships no reporter, no job and no cron, so this file copies
 * them in, with Action Scheduler, and removes them afterwards.
 */

/** The fixtures this file copies into the theme, by their path in the starter. */
const REPORTING_FIXTURES = [
    'theme/app/Reporters/SmokeReporter.php' => 'SmokeReporter.php',
    'theme/app/Reporters/SmokeSentry.php' => 'SmokeSentry.php',
    'theme/app/Reporters/SmokeOpenTelemetry.php' => 'SmokeOpenTelemetry.php',
    'theme/app/Jobs/SmokeFailingJob.php' => 'SmokeFailingJob.php',
    'theme/app/Jobs/SmokeFailingJobHandler.php' => 'SmokeFailingJobHandler.php',
    'theme/app/Jobs/SmokeFailingCron.php' => 'SmokeFailingCron.php',
];

const SMOKE_JOB_HOOK = 'foehn/app/jobs/smoke_failing_job';

const SMOKE_CRON_HOOK = 'foehn/app/jobs/smoke_failing_cron';

/**
 * What the fixture reporter got, in order.
 *
 * @return list<array{class: string, message: string, context: array<string, scalar|null>}>
 */
function smokeReports(): array
{
    $reports = json_decode((string) Site::wp('wp option get foehn_smoke_reports --format=json'), true);

    return is_array($reports) ? array_values($reports) : [];
}

/**
 * The IDs of the Action Scheduler actions of a hook with a status.
 *
 * @return list<int>
 */
function smokeActions(string $hook, string $status): array
{
    $ids = (string) Site::wp(sprintf(
        'wp action-scheduler action list --hook=%s --status=%s --field=id',
        escapeshellarg($hook),
        escapeshellarg($status),
    ));

    return array_map(intval(...), array_values(array_filter(explode("\n", trim($ids)))));
}

/**
 * Remove what the file wrote: the fixtures, the directories it made, the actions of the
 * fixtures and the option of the reporter.
 */
function reportingCleanUp(): void
{
    foreach ([SMOKE_JOB_HOOK, SMOKE_CRON_HOOK] as $hook) {
        Site::wp(sprintf(
            'wp eval %s',
            escapeshellarg(sprintf(
                'if (function_exists("as_unschedule_all_actions")) { as_unschedule_all_actions("%s"); }',
                $hook,
            )),
        ));
    }

    foreach (array_keys(REPORTING_FIXTURES) as $fixture) {
        if (is_file(Site::path($fixture))) {
            unlink(Site::path($fixture));
        }
    }

    // The starter has neither directory: remove them when the fixtures left them empty.
    foreach (['theme/app/Reporters', 'theme/app/Jobs'] as $directory) {
        if (is_dir(Site::path($directory)) && scandir(Site::path($directory)) === ['.', '..']) {
            rmdir(Site::path($directory));
        }
    }

    Site::wp('wp option delete foehn_smoke_reports');
}

beforeAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    smokeActivatePlugin('action-scheduler');
    reportingCleanUp();

    foreach (REPORTING_FIXTURES as $fixture => $source) {
        if (!is_dir(dirname(Site::path($fixture)))) {
            mkdir(dirname(Site::path($fixture)), 0o775, true);
        }

        copy(__DIR__ . '/fixtures/' . $source, Site::path($fixture));
    }

    Site::wp('wp foehn discovery:clear');
});

afterAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    reportingCleanUp();
    smokeUninstallPlugin('action-scheduler');
    Site::wp('wp foehn discovery:clear');
    Site::run('wp foehn errors --clear');
});

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');

    Site::wp('wp option delete foehn_smoke_reports');
    Site::run('wp foehn errors --clear');
});

it('gives an exception from report() to the reporter, and records it as handled', function () {
    $result = Site::run(
        "wp eval 'Studiometa\\Foehn\\report(new RuntimeException(\"Reporting smoke report\"), [\"order\" => 7]);'",
    );

    expect($result['status'])->toBe(0, $result['output']);
    expect(smokeReports())->toBe([[
        'class' => RuntimeException::class,
        'message' => 'Reporting smoke report',
        'context' => ['order' => 7, 'source' => 'report'],
    ]]);

    $errors = json_decode((string) Site::wp('wp foehn errors --format=json'), true);
    $errors = is_array($errors) ? $errors : [];

    expect($errors[0]['exception.message'] ?? null)->toBe('Reporting smoke report');
    expect($errors[0]['handled'] ?? null)->toBeTrue();
    expect($errors[0]['source'] ?? null)->toBe('report');
});

it('discovers a class that extends an adapter, which does nothing without the SDK', function () {
    $result = json_decode(
        (string) Site::wp('wp eval-file tests/framework-smoke/fixtures/reporting-adapters.php'),
        true,
    );

    expect($result)->toBe([
        'sentry' => false,
        'openTelemetry' => false,
        'reporters' => [
            'App\\Reporters\\SmokeOpenTelemetry',
            'App\\Reporters\\SmokeReporter',
            'App\\Reporters\\SmokeSentry',
        ],
    ]);
    expect(array_column(smokeReports(), 'message'))->toBe(['Reporting smoke adapters']);
});

it('gives an exception that WP-CLI catches to the reporter in production', function () {
    $result = Site::run(
        "env WP_ENVIRONMENT_TYPE=production wp eval 'throw new RuntimeException(\"Reporting smoke wp-cli\");'",
    );

    expect($result['status'])->toBe(1, $result['output']);
    expect($result['output'])->toContain('Error: RuntimeException: Reporting smoke wp-cli');
    expect(smokeReports())->toBe([[
        'class' => RuntimeException::class,
        'message' => 'Reporting smoke wp-cli',
        'context' => ['source' => 'wp-cli'],
    ]]);
});

it('does not give an uncaught exception to the reporter', function () {
    $result = Site::run("wp eval 'throw new Error(\"Reporting smoke uncaught\");'");

    expect($result['status'])->not->toBe(0, $result['output']);
    expect(smokeReports())->toBe([]);
});

it('gives the exception of a job to the reporter once, and Action Scheduler marks the action failed', function () {
    // Due in an hour, so that no queue run takes it before the test runs it.
    $dispatch = Site::run(
        "wp eval 'Studiometa\\Foehn\\dispatch(new App\\Jobs\\SmokeFailingJob(\"Reporting smoke job\"), 3600);'",
    );

    expect($dispatch['status'])->toBe(0, $dispatch['output']);

    $pending = smokeActions(SMOKE_JOB_HOOK, 'pending');

    expect($pending)->toHaveCount(1);

    // A command of Action Scheduler: its runner catches the exception, so WP-CLI does
    // not get it, and the reporter must still get it once.
    Site::run('wp action-scheduler action run ' . $pending[0]);

    $failed = smokeActions(SMOKE_JOB_HOOK, 'failed');

    expect($failed)->toHaveCount(1);
    expect(smokeReports())->toBe([[
        'class' => RuntimeException::class,
        'message' => 'Reporting smoke job',
        'context' => [
            'source' => 'job',
            'job.class' => 'App\\Jobs\\SmokeFailingJobHandler',
            'job.hook' => SMOKE_JOB_HOOK,
            'job.group' => 'smoke',
            'action_id' => $failed[0],
        ],
    ]]);

    $errors = json_decode((string) Site::wp('wp foehn errors --format=json'), true);
    $errors = is_array($errors) ? $errors : [];

    expect($errors[0]['exception.type'] ?? null)->toBe(RuntimeException::class);
    expect($errors[0]['exception.message'] ?? null)->toBe('Reporting smoke job');
    expect($errors[0]['handled'] ?? null)->toBeTrue();
    expect($errors[0]['source'] ?? null)->toBe('job');
});

it('discovers a monitored cron with its slug and its schedule', function () {
    $monitor = json_decode((string) Site::wp('wp eval-file tests/framework-smoke/fixtures/cron-monitor.php'), true);

    expect($monitor)->toBe([
        'slug' => 'foehn-app-jobs-smoke_failing_cron',
        'intervalSeconds' => null,
        'expression' => '0 0 1 1 *',
    ]);
});

it('gives the exception of a cron to the reporter, and Action Scheduler marks the action failed', function () {
    // Føhn schedules the cron when WordPress loads. Its next run is on 1 January.
    $pending = smokeActions(SMOKE_CRON_HOOK, 'pending');

    expect($pending)->toHaveCount(1);

    Site::run('wp action-scheduler action run ' . $pending[0]);

    $failed = smokeActions(SMOKE_CRON_HOOK, 'failed');

    expect($failed)->toHaveCount(1);
    expect(smokeReports())->toBe([[
        'class' => LogicException::class,
        'message' => 'Reporting smoke cron',
        'context' => [
            'source' => 'cron',
            'job.class' => 'App\\Jobs\\SmokeFailingCron',
            'job.hook' => SMOKE_CRON_HOOK,
            'job.group' => 'smoke',
            'action_id' => $failed[0],
        ],
    ]]);
});
