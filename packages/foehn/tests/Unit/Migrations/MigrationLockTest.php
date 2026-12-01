<?php

declare(strict_types=1);

use Studiometa\Foehn\Migrations\MigrationLock;

beforeEach(function () {
    wp_stub_reset();
    $this->wpdb = $GLOBALS['wpdb'] ?? null;
    $GLOBALS['wpdb'] = migrationLockDatabase();
});

afterEach(function () {
    $GLOBALS['wpdb'] = $this->wpdb;
});

describe('MigrationLock', function () {
    it('takes a free lock and writes a token that starts with the time', function () {
        $token = new MigrationLock()->acquire(1000);

        expect($token)->toMatch('/^1000:[0-9a-f]{16}$/');
        expect($GLOBALS['wp_stub_options']['foehn_migrate_lock'])->toBe($token);
    });

    it('adds the option with INSERT IGNORE, so two runs cannot both add it', function () {
        new MigrationLock()->acquire(1000);

        expect($GLOBALS['wpdb']->queries[0])->toStartWith('INSERT IGNORE INTO wp_options');
    });

    it('refuses a lock that another run holds', function () {
        $token = new MigrationLock()->acquire(1000);

        expect(new MigrationLock()->acquire(1000 + MigrationLock::STALE_AFTER - 1))->toBeNull();
        expect($GLOBALS['wp_stub_options']['foehn_migrate_lock'])->toBe($token);
    });

    it('takes over a lock older than one hour', function () {
        new MigrationLock()->acquire(1000);

        $token = new MigrationLock()->acquire(1000 + MigrationLock::STALE_AFTER);

        expect($token)->toStartWith((1000 + MigrationLock::STALE_AFTER) . ':');
        expect($GLOBALS['wp_stub_options']['foehn_migrate_lock'])->toBe($token);
    });

    it('takes over a lock that is not a time', function () {
        $GLOBALS['wp_stub_options']['foehn_migrate_lock'] = 'broken';

        expect(new MigrationLock()->acquire(1000))->not->toBeNull();
    });

    it('reads the time of a lock that is only a time', function () {
        $GLOBALS['wp_stub_options']['foehn_migrate_lock'] = '1000';

        expect(new MigrationLock()->acquire(1001))->toBeNull();
    });

    it('does not take over a stale lock that another run took over first', function () {
        $GLOBALS['wp_stub_options']['foehn_migrate_lock'] = '1';
        $database = $GLOBALS['wpdb'];

        // The other run takes the stale lock between the read and the update of this one.
        $GLOBALS['wpdb'] = new class($database) extends wpdb {
            public function __construct(
                private wpdb $database,
            ) {}

            public function prepare(string $query, mixed ...$args): string
            {
                return $this->database->prepare($query, ...$args);
            }

            public function query(string $query): int|bool
            {
                return $this->database->query($query);
            }

            public function get_var(string $query): ?string
            {
                $value = $this->database->get_var($query);
                $GLOBALS['wp_stub_options']['foehn_migrate_lock'] = '5000';

                return $value;
            }
        };

        expect(new MigrationLock()->acquire(5000))->toBeNull();
    });

    it('releases the lock', function () {
        $lock = new MigrationLock();
        $lock->release($lock->acquire(1000) ?? '');

        expect($GLOBALS['wp_stub_options'])->not->toHaveKey('foehn_migrate_lock');
        expect(new MigrationLock()->acquire(1001))->not->toBeNull();
    });

    it('does not release a lock that another run took over', function () {
        $stale = new MigrationLock()->acquire(1000) ?? '';
        $current = new MigrationLock()->acquire(1000 + MigrationLock::STALE_AFTER);

        new MigrationLock()->release($stale);

        expect($GLOBALS['wp_stub_options']['foehn_migrate_lock'])->toBe($current);
    });

    it('removes the option from the options cache after a write', function () {
        $GLOBALS['wp_stub_object_cache']['options'] = ['notoptions' => ['foehn_migrate_lock' => true, 'other' => true]];

        new MigrationLock()->acquire(1000);

        expect($GLOBALS['wp_stub_object_cache']['options']['notoptions'])->toBe(['other' => true]);
    });
});
