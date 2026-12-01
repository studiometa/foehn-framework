<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Migrations\MigrateStatusCommand;
use Studiometa\Foehn\Migrations\MigrationCatalog;
use Studiometa\Foehn\Migrations\MigrationHistory;
use Tests\Fixtures\Migrations\MoveShopOption;
use Tests\Fixtures\Migrations\RebuildIndex;
use Tests\Fixtures\Migrations\RenameColourMeta;

function migrateStatusCommand(?string $appPath = null): MigrateStatusCommand
{
    $container = bootTestContainer();

    return new MigrateStatusCommand(
        new WpCli(),
        new MigrationCatalog(testDiscoveryRunner($container, $appPath ?? testFixturePath('Migrations')), $container),
        new MigrationHistory(),
    );
}

/**
 * @return list<string>
 */
function migrateStatusMessages(string $call): array
{
    return array_column(array_column(wp_stub_get_calls($call), 'args'), 'message');
}

beforeEach(fn() => wp_stub_reset());

afterEach(fn() => tearDownTestContainer());

describe('wp foehn migrate:status', function () {
    it('is registered as foehn migrate:status, and does not write', function () {
        $attribute = new ReflectionClass(MigrateStatusCommand::class)->getAttributes(
            AsCliCommand::class,
        )[0]->newInstance();

        expect($attribute->name)->toBe('migrate:status');
        expect($attribute->writes)->toBeFalse();
    });

    it('lists each migration as run, with its time, or pending, in run order', function () {
        new MigrationHistory()->record('2026-11-10_move_shop_option', 1_764_583_200);
        $GLOBALS['wp_stub_calls'] = [];

        migrateStatusCommand()([], []);

        expect(migrateStatusMessages('wp_cli_log'))->toBe([
            'pending  -                         2026-11-2_rename_colour_meta  ' . RenameColourMeta::class,
            'run      2025-12-01T10:00:00+00:00 2026-11-10_move_shop_option  ' . MoveShopOption::class,
            'pending  -                         2026-11-20_rebuild_index  ' . RebuildIndex::class,
            '1 run, 2 pending, 0 missing.',
        ]);
        expect(wp_stub_get_calls('update_option'))->toBe([]);
    });

    it('lists the names in the history that no class has, as missing', function () {
        new MigrationHistory()->record('2026-10-01_deleted_migration', 1_764_583_200);
        $GLOBALS['wp_stub_calls'] = [];

        migrateStatusCommand()([], []);

        expect(migrateStatusMessages('wp_cli_log'))
            ->toContain('missing  2025-12-01T10:00:00+00:00 2026-10-01_deleted_migration  no class has this name')
            ->toContain('0 run, 3 pending, 1 missing.');
    });

    it('warns when two migrations have the same name', function () {
        migrateStatusCommand(testFixturePath('DuplicateMigrations'))([], []);

        expect(migrateStatusMessages('wp_cli_warning')[0])->toContain('More than one migration has the same name');
        expect(wp_stub_get_calls('wp_cli_error'))->toBe([]);
    });

    it('says how to create a migration when there is none and none ran', function () {
        migrateStatusCommand(testAppPath())([], []);

        expect(migrateStatusMessages('wp_cli_log'))->toBe([
            'No migrations found. Create one with: wp foehn make:migration <name>',
        ]);
    });
});
