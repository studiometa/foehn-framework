<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * The PSR-3 logger, against a real WordPress.
 *
 * The unit suite proves that the kernel binds the logger of `LoggerConfig` and that the
 * section extension writes to it. What only a real site can show is that the config file
 * of a theme sets the logger, that the container makes the class of the theme, and that
 * the Twig extension discovery gives that logger to `foehn_section()`. The starter ships
 * no logger, so this file copies one in and removes it afterwards.
 */

const LOGGER_FIXTURE = 'theme/app/Logging/SmokeLogger.php';

const LOGGER_CONFIG_FIXTURE = 'theme/app/logger.config.php';

/**
 * What the fixture logger got, in order.
 *
 * @return list<array{level: string, message: string, context: array<string, mixed>}>
 */
function smokeLogs(): array
{
    $records = json_decode((string) Site::wp('wp option get foehn_smoke_logs --format=json'), true);

    return is_array($records) ? array_values($records) : [];
}

/**
 * Remove what the file wrote: the logger, its directory, the config file and the option.
 */
function loggerCleanUp(): void
{
    foreach ([LOGGER_FIXTURE, LOGGER_CONFIG_FIXTURE] as $fixture) {
        if (is_file(Site::path($fixture))) {
            unlink(Site::path($fixture));
        }
    }

    if (is_dir(dirname(Site::path(LOGGER_FIXTURE)))) {
        rmdir(dirname(Site::path(LOGGER_FIXTURE)));
    }

    Site::wp('wp option delete foehn_smoke_logs');
}

beforeAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    loggerCleanUp();
    mkdir(dirname(Site::path(LOGGER_FIXTURE)), 0o775, true);
    copy(__DIR__ . '/fixtures/SmokeLogger.php', Site::path(LOGGER_FIXTURE));
    copy(__DIR__ . '/fixtures/logger-config.php', Site::path(LOGGER_CONFIG_FIXTURE));
    Site::wp('wp foehn discovery:clear');
});

afterAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    loggerCleanUp();
    Site::wp('wp foehn discovery:clear');
});

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');

    Site::wp('wp option delete foehn_smoke_logs');
});

it('gives the duplicate section warning to the logger of logger.config.php', function () {
    expect(Site::wp('wp eval-file tests/framework-smoke/fixtures/duplicate-section.php'))->toBe('rendered');
    expect(smokeLogs())->toBe([[
        'level' => 'warning',
        'message' => "section 'posts' is declared more than once; skipping the duplicate.",
        'context' => ['section' => 'posts'],
    ]]);
});
