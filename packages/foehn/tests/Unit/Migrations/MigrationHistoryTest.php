<?php

declare(strict_types=1);

use Studiometa\Foehn\Migrations\MigrationHistory;
use Tests\Fixtures\Migrations\MoveShopOption;
use Tests\Fixtures\Migrations\RebuildIndex;
use Tests\Fixtures\Migrations\RenameColourMeta;

beforeEach(fn() => wp_stub_reset());

describe('MigrationHistory', function () {
    it('is empty when no migration ran', function () {
        expect(new MigrationHistory()->all())->toBe([]);
    });

    it('records the name and the time in UTC, in an option that is not autoloaded', function () {
        $history = new MigrationHistory();

        $history->record('2026-11-10_move_shop_option', 1_764_583_200);
        $history->record('2026-11-20_rebuild_index', 1_764_586_800);

        expect($history->all())->toBe([
            '2026-11-10_move_shop_option' => '2025-12-01T10:00:00+00:00',
            '2026-11-20_rebuild_index' => '2025-12-01T11:00:00+00:00',
        ]);
        expect(wp_stub_get_calls('update_option')[1]['args'])->toMatchArray([
            'option' => 'foehn_migrations',
            'autoload' => false,
        ]);
    });

    it('ignores an option that is not a list of names and dates', function () {
        $GLOBALS['wp_stub_options']['foehn_migrations'] = 'broken';

        expect(new MigrationHistory()->all())->toBe([]);

        $GLOBALS['wp_stub_options']['foehn_migrations'] = ['2026-11-10_move_shop_option' => 3];

        expect(new MigrationHistory()->all())->toBe([]);
    });

    it('gives the migrations that have not run, in order', function () {
        $GLOBALS['wp_stub_options']['foehn_migrations'] = [
            '2026-11-10_move_shop_option' => '2025-12-01T10:00:00+00:00',
        ];
        $migrations = [new RenameColourMeta(), new MoveShopOption(), new RebuildIndex()];

        expect(new MigrationHistory()->pending($migrations))->toBe([$migrations[0], $migrations[2]]);
    });

    it('throws when the history cannot be written', function () {
        $GLOBALS['wp_stub_failing_options'] = ['foehn_migrations'];

        expect(fn() => new MigrationHistory()->record('2026-11-10_move_shop_option', 1000))
            ->toThrow(RuntimeException::class, 'The foehn_migrations option could not be written.');
    });
});
