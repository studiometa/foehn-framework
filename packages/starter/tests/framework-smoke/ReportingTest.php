<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * Error reporting, against a real WordPress.
 *
 * The unit suite proves what `Reporting` does with fixture reporters. What only a real
 * site can show is that discovery finds a reporter in `theme/app/Reporters/`, that
 * `report()` reaches it, and that an exception WP-CLI catches around a command reaches
 * it in production, where the error recorder is off. The starter ships no reporter, so
 * this file copies one in and removes it afterwards.
 */

const REPORTER_FIXTURE = 'theme/app/Reporters/SmokeReporter.php';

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
 * Remove what the file wrote: the reporter, its directory and its option.
 */
function reportingCleanUp(): void
{
    if (is_file(Site::path(REPORTER_FIXTURE))) {
        unlink(Site::path(REPORTER_FIXTURE));
    }

    if (is_dir(dirname(Site::path(REPORTER_FIXTURE)))) {
        rmdir(dirname(Site::path(REPORTER_FIXTURE)));
    }

    Site::wp('wp option delete foehn_smoke_reports');
}

beforeAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    reportingCleanUp();
    mkdir(dirname(Site::path(REPORTER_FIXTURE)), 0o775, true);
    copy(__DIR__ . '/fixtures/SmokeReporter.php', Site::path(REPORTER_FIXTURE));
    Site::wp('wp foehn discovery:clear');
});

afterAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    reportingCleanUp();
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

    expect($errors[0]['message'] ?? null)->toBe('Reporting smoke report');
    expect($errors[0]['handled'] ?? null)->toBeTrue();
    expect($errors[0]['source'] ?? null)->toBe('report');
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
