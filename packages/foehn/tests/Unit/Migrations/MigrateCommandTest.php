<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Migrations\MigrateCommand;
use Studiometa\Foehn\Migrations\MigrationCatalog;
use Studiometa\Foehn\Migrations\MigrationHistory;
use Studiometa\Foehn\Migrations\MigrationLock;
use Tests\Fixtures\DuplicateMigrations\FirstSameName;
use Tests\Fixtures\DuplicateMigrations\SecondSameName;
use Tests\Fixtures\Migrations\MoveShopOption;
use Tests\Fixtures\Migrations\RebuildIndex;
use Tests\Fixtures\Migrations\RenameColourMeta;

/**
 * The command over tests/Fixtures/Migrations, or over another app.
 */
function migrateCommand(?string $appPath = null): MigrateCommand
{
    $container = bootTestContainer();

    return new MigrateCommand(
        new WpCli(),
        new MigrationCatalog(testDiscoveryRunner($container, $appPath ?? testFixturePath('Migrations')), $container),
        new MigrationHistory(),
        new MigrationLock(),
    );
}

/**
 * The names of the migrations that ran, in order.
 *
 * @return list<string>
 */
function migratedNames(): array
{
    return array_column(array_column(wp_stub_get_calls('migration_up'), 'args'), 'name');
}

/**
 * @return list<string>
 */
function migrateMessages(string $call): array
{
    return array_column(array_column(wp_stub_get_calls($call), 'args'), 'message');
}

beforeEach(function () {
    wp_stub_reset();
    $this->wpdb = $GLOBALS['wpdb'] ?? null;
    $GLOBALS['wpdb'] = migrationLockDatabase();
});

afterEach(function () {
    unset($GLOBALS['migration_failure']);
    $GLOBALS['wpdb'] = $this->wpdb;
    tearDownTestContainer();
});

describe('wp foehn migrate', function () {
    it('is registered as foehn migrate, and writes', function () {
        $attribute = new ReflectionClass(MigrateCommand::class)->getAttributes(AsCliCommand::class)[0]->newInstance();

        expect($attribute->name)->toBe('migrate');
        expect($attribute->writes)->toBeTrue();
    });

    it('runs every pending migration in order, and records each one', function () {
        migrateCommand()([], []);

        expect(migratedNames())->toBe([
            '2026-11-2_rename_colour_meta',
            '2026-11-10_move_shop_option',
            '2026-11-20_rebuild_index',
        ]);
        expect(array_keys(new MigrationHistory()->all()))->toBe(migratedNames());
        expect(migrateMessages('wp_cli_log')[0])
            ->toBe('Migrating: 2026-11-2_rename_colour_meta  ' . RenameColourMeta::class);
        expect(migrateMessages('wp_cli_success'))->toBe(['3 migrations run.']);
        expect(wp_stub_get_calls('wp_cli_error'))->toBe([]);
    });

    it('runs nothing on a second run', function () {
        migrateCommand()([], []);
        $GLOBALS['wp_stub_calls'] = [];

        migrateCommand()([], []);

        expect(migratedNames())->toBe([]);
        expect(migrateMessages('wp_cli_success'))->toBe(['Nothing to migrate.']);
    });

    it('runs only the migrations that have not run', function () {
        new MigrationHistory()->record('2026-11-10_move_shop_option', 1000);

        migrateCommand()([], []);

        expect(migratedNames())->toBe(['2026-11-2_rename_colour_meta', '2026-11-20_rebuild_index']);
        expect(migrateMessages('wp_cli_success'))->toBe(['2 migrations run.']);
    });

    it('releases the lock after the run', function () {
        migrateCommand()([], []);

        expect($GLOBALS['wp_stub_options'])->not->toHaveKey(MigrationLock::OPTION);
    });

    it('stops at the first migration that throws, names it, and does not record it', function () {
        $GLOBALS['migration_failure'] = 'the index could not be written';

        migrateCommand()([], []);

        expect(migratedNames())->toBe(['2026-11-2_rename_colour_meta', '2026-11-10_move_shop_option']);
        expect(array_keys(new MigrationHistory()->all()))->toBe(migratedNames());
        expect(wp_stub_get_calls('wp_cli_error')[0]['args']['exit'])->toBeTrue();
        expect(migrateMessages('wp_cli_error'))->toBe([
            '2026-11-20_rebuild_index (' . RebuildIndex::class . ') failed: the index could not be written',
        ]);
        expect(wp_stub_get_calls('wp_cli_success'))->toBe([]);
        expect($GLOBALS['wp_stub_options'])->not->toHaveKey(MigrationLock::OPTION);
    });

    it('stops when a migration ran but its history cannot be written', function () {
        $GLOBALS['wp_stub_failing_options'] = ['foehn_migrations'];

        migrateCommand()([], []);

        expect(migratedNames())->toBe(['2026-11-2_rename_colour_meta']);
        expect(migrateMessages('wp_cli_error'))->toBe([
            '2026-11-2_rename_colour_meta ('
                . RenameColourMeta::class
                . ') ran, but it was not recorded, so the next run runs it again: The foehn_migrations option could not be written.',
        ]);
        expect(wp_stub_get_calls('wp_cli_success'))->toBe([]);
        expect($GLOBALS['wp_stub_options'])->not->toHaveKey(MigrationLock::OPTION);
    });

    it('runs the failed migration again on the next run', function () {
        $GLOBALS['migration_failure'] = 'the index could not be written';
        migrateCommand()([], []);
        unset($GLOBALS['migration_failure']);
        $GLOBALS['wp_stub_calls'] = [];

        migrateCommand()([], []);

        expect(migratedNames())->toBe(['2026-11-20_rebuild_index']);
    });

    it('refuses to run while another run holds the lock', function () {
        new MigrationLock()->acquire(time());

        migrateCommand()([], []);

        expect(migratedNames())->toBe([]);
        expect(migrateMessages('wp_cli_error')[0])->toStartWith('Another `wp foehn migrate` is running');
        expect($GLOBALS['wp_stub_options'])->toHaveKey(MigrationLock::OPTION);
    });

    it('takes over a stale lock', function () {
        new MigrationLock()->acquire(time() - MigrationLock::STALE_AFTER);

        migrateCommand()([], []);

        expect(migratedNames())->toHaveCount(3);
    });

    it('refuses to run when two migrations have the same name', function () {
        migrateCommand(testFixturePath('DuplicateMigrations'))([], []);

        expect(migratedNames())->toBe([]);
        expect(migrateMessages('wp_cli_error')[0])
            ->toContain('More than one migration has the same name')
            ->toContain("'2026-11-02_same_name': " . FirstSameName::class . ', ' . SecondSameName::class);
    });

    it('lists the pending migrations in order and runs nothing on --dry-run', function () {
        new MigrationHistory()->record('2026-11-2_rename_colour_meta', 1000);
        $GLOBALS['wp_stub_calls'] = [];

        migrateCommand()([], ['dry-run' => true]);

        expect(migratedNames())->toBe([]);
        expect(wp_stub_get_calls('update_option'))->toBe([]);
        expect(migrateMessages('wp_cli_log'))->toBe([
            'Would run, in order:',
            '  2026-11-10_move_shop_option  ' . MoveShopOption::class,
            '  2026-11-20_rebuild_index  ' . RebuildIndex::class,
        ]);
    });

    it('says there is nothing to migrate on --dry-run when every migration ran', function () {
        migrateCommand()([], []);
        $GLOBALS['wp_stub_calls'] = [];

        migrateCommand()([], ['dry-run' => true]);

        expect(migrateMessages('wp_cli_log'))->toBe(['Nothing to migrate.']);
    });

    it('says how to create a migration when the project has none', function () {
        migrateCommand(testAppPath())([], []);

        expect(migrateMessages('wp_cli_log'))->toBe([
            'No migrations found. Create one with: wp foehn make:migration <name>',
        ]);
        expect(wp_stub_get_calls('wp_cli_error'))->toBe([]);
    });
});
