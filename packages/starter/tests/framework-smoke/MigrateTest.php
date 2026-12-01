<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * `wp foehn migrate`, `migrate:status` and `make:migration`, against a real WordPress.
 *
 * The unit suite runs migrations from fixture classes, over stubbed options and a fake
 * `wpdb`. What only a real site can show is that discovery finds a class in
 * `theme/app/Migrations/`, that the history and the lock are real options, and that the
 * commands end with the right exit status. The starter ships no migration, so this file
 * copies one in and removes it afterwards.
 */

const MIGRATION_FIXTURE = 'theme/app/Migrations/SmokeMigration.php';

/**
 * Remove what the file wrote: the migration, its history, its counter and the lock.
 */
function migrateCleanUp(): void
{
    if (is_file(Site::path(MIGRATION_FIXTURE))) {
        unlink(Site::path(MIGRATION_FIXTURE));
    }

    foreach (['foehn_migrations', 'foehn_smoke_migration_runs', 'foehn_migrate_lock'] as $option) {
        Site::wp('wp option delete ' . $option);
    }
}

beforeAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    migrateCleanUp();
    copy(__DIR__ . '/fixtures/SmokeMigration.php', Site::path(MIGRATION_FIXTURE));
    Site::wp('wp foehn discovery:clear');
});

afterAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    migrateCleanUp();
    Site::wp('wp foehn discovery:clear');
});

beforeEach(
    fn() => Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.'),
);

it('lists the migration as pending, and runs nothing on --dry-run', function () {
    $status = Site::run('wp foehn migrate:status < /dev/null');
    $dryRun = Site::run('wp foehn migrate --dry-run < /dev/null');

    expect($status['status'])->toBe(0, $status['output']);
    expect($status['output'])
        ->toMatch('/^pending +- +2026-12-01_smoke_migration +App\\\\Migrations\\\\SmokeMigration$/m');
    expect($dryRun['output'])->toContain('  2026-12-01_smoke_migration  App\\Migrations\\SmokeMigration');
    expect(Site::wp('wp option get foehn_smoke_migration_runs'))->toBeNull();
});

it('refuses to run while another run holds the lock', function () {
    Site::wp('wp option add foehn_migrate_lock "$(date +%s)" --autoload=no');

    $result = Site::run('wp foehn migrate < /dev/null');

    Site::wp('wp option delete foehn_migrate_lock');

    expect($result['status'])->toBe(1, $result['output']);
    expect($result['output'])->toContain('Another `wp foehn migrate` is running');
    expect(Site::wp('wp option get foehn_smoke_migration_runs'))->toBeNull();
});

it('refuses to migrate in production without --force', function () {
    $result = Site::run('env WP_ENVIRONMENT_TYPE=production wp foehn migrate < /dev/null');

    expect($result['status'])->toBe(1, $result['output']);
    expect($result['output'])->toContain("changes content or files, and wp_get_environment_type() is 'production'");
    expect(Site::wp('wp option get foehn_smoke_migration_runs'))->toBeNull();
});

it('runs the migration once, and nothing the second time', function () {
    $first = Site::run('wp foehn migrate < /dev/null');
    $second = Site::run('wp foehn migrate < /dev/null');

    expect($first['status'])->toBe(0, $first['output']);
    expect($first['output'])->toContain('Migrating: 2026-12-01_smoke_migration');
    expect($first['output'])->toContain('1 migration run.');
    expect($second['status'])->toBe(0, $second['output']);
    expect($second['output'])->toContain('Nothing to migrate.');
    expect(Site::wp('wp option get foehn_smoke_migration_runs'))->toBe('1');
    expect(Site::wp('wp option get foehn_migrate_lock'))->toBeNull();
});

it('lists the migration as run, with the time it ran', function () {
    $status = Site::run('wp foehn migrate:status < /dev/null');

    expect($status['status'])->toBe(0, $status['output']);
    expect($status['output'])
        ->toMatch(
            '/^run +\\d{4}-\\d{2}-\\d{2}T[^ ]+ +2026-12-01_smoke_migration +App\\\\Migrations\\\\SmokeMigration$/m',
        );
    expect($status['output'])->toContain('1 run, 0 pending, 0 missing.');
});

it('reports the file make:migration would write, and writes nothing', function () {
    $result = Site::run('wp foehn make:migration rename-event-date --dry-run --format=json < /dev/null');
    $output = $result['output'];
    $start = strpos($output, '{');
    $end = strrpos($output, '}');
    $report = $start === false || $end === false ? null : json_decode(substr($output, $start, $end - $start + 1), true);

    expect($result['status'])->toBe(0, $output);
    expect($report['files'][0]['status'] ?? null)->toBe('would-create', $output);
    expect($report['files'][0]['path'])->toEndWith('/app/Migrations/RenameEventDate.php');
    expect($report['files'][0]['contents'])->toContain('implements MigratesUp');
    expect(Site::path('theme/app/Migrations/RenameEventDate.php'))->not->toBeFile();
});
