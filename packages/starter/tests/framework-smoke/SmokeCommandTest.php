<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * `wp foehn smoke`, against a real WordPress.
 *
 * The unit suite proves the list of URLs, the thresholds and the known errors file. What
 * only a real site can show is that the command finds the pages of the starter, that
 * the site accepts its signature, and that a warning PHP does not show on the page still
 * makes the command fail with that URL and that error.
 */

const SMOKE_WARNING_FIXTURE = 'theme/app/Hooks/SmokeWarning.php';

const SMOKE_KNOWN_ERRORS = 'smoke-known-errors.json';

/** The JSON report, written in the project so the test can read it. */
const SMOKE_REPORT = 'var/smoke-report.json';

/**
 * Run `wp foehn smoke` with options, and give its status, its output and its report.
 *
 * @return array{status: int, output: string, report: array<string, mixed>}
 */
function smokeCommand(string $options = ''): array
{
    if (is_file(Site::path(SMOKE_REPORT))) {
        unlink(Site::path(SMOKE_REPORT));
    }

    $run = Site::run(trim('wp foehn smoke --output=' . SMOKE_REPORT . ' ' . $options));
    $report = is_file(Site::path(SMOKE_REPORT))
        ? json_decode((string) file_get_contents(Site::path(SMOKE_REPORT)), true)
        : null;

    return [...$run, 'report' => is_array($report) ? $report : []];
}

/**
 * The entry of the report for the home page.
 *
 * @param array<string, mixed> $report
 * @return array<string, mixed>
 */
function smokeHome(array $report): array
{
    foreach ($report['urls'] ?? [] as $url) {
        if (rtrim((string) $url['url'], '/') === rtrim((string) Site::url(), '/')) {
            return $url;
        }
    }

    return [];
}

function smokeCommandCleanUp(): void
{
    foreach ([SMOKE_WARNING_FIXTURE, SMOKE_KNOWN_ERRORS, SMOKE_REPORT] as $file) {
        if (is_file(Site::path($file))) {
            unlink(Site::path($file));
        }
    }
}

beforeAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    smokeCommandCleanUp();
    copy(__DIR__ . '/fixtures/SmokeWarning.php', Site::path(SMOKE_WARNING_FIXTURE));
    Site::wp('wp foehn discovery:clear');
    Site::wp('wp foehn cache:clear');
    Site::run('wp foehn errors --clear');
});

afterAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    smokeCommandCleanUp();
    Site::wp('wp foehn discovery:clear');
    Site::run('wp foehn errors --clear');
});

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');
});

it('lists the URLs of the starter without a request', function () {
    $run = Site::run('wp foehn smoke --dry-run');

    expect($run['status'])->toBe(0, $run['output']);
    expect($run['output'])->toContain((string) Site::url() . '/  (home)', '(template 404)', '(template search)');
});

it('fails with the URL and the error of a page that raises a warning', function () {
    $run = smokeCommand();
    $home = smokeHome($run['report']);

    expect($run['status'])->toBe(1, $run['output']);
    expect($run['output'])->toContain('FAIL 200', 'warning E_USER_WARNING: Smoke command warning');
    expect($home['failed'] ?? null)->toBeTrue();
    expect($home['errors'][0]['message'] ?? null)->toBe('Smoke command warning');
    expect($home['errors'][0]['file'] ?? null)->toBe('theme/app/Hooks/SmokeWarning.php');
    expect($run['report']['failOn'] ?? null)->toBe('warning');
});

it('passes when the warning is a known error, and reports a known error that matched nothing', function () {
    $fingerprint = smokeHome(smokeCommand()['report'])['errors'][0]['fingerprint'] ?? '';

    file_put_contents(
        Site::path(SMOKE_KNOWN_ERRORS),
        json_encode([
            ['fingerprint' => $fingerprint, 'reason' => 'The smoke test raises it.'],
            ['fingerprint' => '00aa11bb', 'reason' => 'Matches nothing.'],
        ]),
    );

    $run = smokeCommand();

    expect($run['status'])->toBe(0, $run['output']);
    expect($run['output'])->toContain('known: The smoke test raises it.', 'The known error 00aa11bb');
    expect($run['report']['unusedKnownErrors'] ?? null)->toBe(['00aa11bb']);
});

it('fails only on exceptions and fatal errors with --fail-on=exception', function () {
    unlink(Site::path(SMOKE_KNOWN_ERRORS));

    $run = smokeCommand('--fail-on=exception');

    expect($run['status'])->toBe(0, $run['output']);
});

it('passes on the starter with no warning', function () {
    unlink(Site::path(SMOKE_WARNING_FIXTURE));
    Site::wp('wp foehn discovery:clear');

    $run = smokeCommand();

    expect($run['status'])->toBe(0, $run['output']);
    expect(array_filter($run['report']['urls'] ?? [], static fn(array $url): bool => $url['failed']))->toBe([]);
});
