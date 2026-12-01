<?php

declare(strict_types=1);

use Studiometa\Foehn\Contracts\MigratesUp;
use Studiometa\Foehn\Migrations\MigrationCatalog;
use Tests\Fixtures\DuplicateMigrations\FirstSameName;
use Tests\Fixtures\DuplicateMigrations\SecondSameName;
use Tests\Fixtures\Migrations\MoveShopOption;
use Tests\Fixtures\Migrations\RebuildIndex;
use Tests\Fixtures\Migrations\RenameColourMeta;

/**
 * A catalog over a fixture directory: tests/Fixtures/Migrations by default.
 */
function migrationCatalog(?string $appPath = null): MigrationCatalog
{
    $container = bootTestContainer();

    return new MigrationCatalog(testDiscoveryRunner($container, $appPath ?? testFixturePath('Migrations')), $container);
}

/**
 * @param list<MigratesUp> $migrations
 * @return list<string>
 */
function migrationClasses(array $migrations): array
{
    return array_map(static fn(MigratesUp $migration): string => $migration::class, $migrations);
}

afterEach(fn() => tearDownTestContainer());

describe('MigrationCatalog', function () {
    it('lists the migrations in natural order of their name', function () {
        expect(migrationClasses(migrationCatalog()->all()))->toBe([
            RenameColourMeta::class,
            MoveShopOption::class,
            RebuildIndex::class,
        ]);
    });

    it('builds each migration, so its name can be read', function () {
        expect(array_map(
            static fn(MigratesUp $migration): string => $migration->name,
            migrationCatalog()->all(),
        ))->toBe([
            '2026-11-2_rename_colour_meta',
            '2026-11-10_move_shop_option',
            '2026-11-20_rebuild_index',
        ]);
    });

    it('orders two migrations with the same name by class name', function () {
        expect(migrationClasses(array_slice(
            migrationCatalog(testFixturePath('DuplicateMigrations'))->all(),
            1,
        )))->toBe([
            FirstSameName::class,
            SecondSameName::class,
        ]);
    });

    it('finds the names that more than one migration has', function () {
        $migrations = migrationCatalog(testFixturePath('DuplicateMigrations'))->all();

        expect(MigrationCatalog::duplicates($migrations))->toBe([
            '2026-11-02_same_name' => [FirstSameName::class, SecondSameName::class],
        ]);
    });

    it('finds no duplicate when each name is unique', function () {
        expect(MigrationCatalog::duplicates(migrationCatalog()->all()))->toBe([]);
    });

    it('is empty when the project has no migration', function () {
        expect(migrationCatalog(testAppPath())->all())->toBe([]);
    });
});
