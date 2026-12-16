<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Run\RunLock;

beforeEach(function () {
    wp_stub_reset();
    $this->wpdb = $GLOBALS['wpdb'] ?? null;
    $GLOBALS['wpdb'] = migrationLockDatabase();
});

afterEach(function () {
    $GLOBALS['wpdb'] = $this->wpdb;
});

describe('RunLock', function () {
    it('is taken by one run at a time', function () {
        $token = new RunLock()->acquire(1000);

        expect($token)->toStartWith('1000:');
        expect($GLOBALS['wp_stub_options'][RunLock::OPTION])->toBe($token);
        expect(new RunLock()->acquire(1001))->toBeNull();
    });

    it('is taken again once it is released', function () {
        $lock = new RunLock();
        $lock->release((string) $lock->acquire(1000));

        expect(new RunLock()->acquire(1001))->not->toBeNull();
    });

    it('is taken over when it is stale', function () {
        new RunLock()->acquire(1000);

        expect(new RunLock()->acquire(1000 + RunLock::STALE_AFTER - 1))->toBeNull();
        expect(new RunLock()->acquire(1000 + RunLock::STALE_AFTER))->not->toBeNull();
    });

    it('does not take a lock that the other run released in between', function () {
        $GLOBALS['wpdb'] = new class extends wpdb {
            public function prepare(string $query, mixed ...$args): string
            {
                return $query;
            }

            public function query(string $query): int|bool
            {
                return 0;
            }

            public function get_var(string $query): ?string
            {
                return null;
            }
        };

        expect(new RunLock()->acquire(1000))->toBeNull();
    });

    it('forgets the option in the cache of the options that are not there', function () {
        wp_cache_set('notoptions', [RunLock::OPTION => true, 'other' => true], 'options');

        new RunLock()->acquire(1000);

        expect(wp_cache_get('notoptions', 'options'))->toBe(['other' => true]);
    });

    it('is not released by the run that lost it', function () {
        $stale = new RunLock()->acquire(1000) ?? '';
        $current = new RunLock()->acquire(1000 + RunLock::STALE_AFTER);

        new RunLock()->release($stale);

        expect($GLOBALS['wp_stub_options'][RunLock::OPTION])->toBe($current);
    });
});

describe('Budget', function () {
    it('has no limit with no seconds', function () {
        expect(Budget::seconds(0)->expired())->toBeFalse();
        expect(Budget::unlimited()->remaining())->toBe(0);
    });

    it('is spent, or has seconds left', function () {
        expect(Budget::spent()->expired())->toBeTrue();
        expect(Budget::seconds(60)->expired())->toBeFalse();
        expect(Budget::seconds(60)->remaining())->toBeGreaterThan(58)->toBeLessThanOrEqual(60);
        expect(Budget::spent()->remaining())->toBe(1);
    });
});
