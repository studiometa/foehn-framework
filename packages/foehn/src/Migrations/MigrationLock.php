<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Migrations;

use Studiometa\Foehn\Helpers\WP;

/**
 * Stops a second `wp foehn migrate` while one runs.
 *
 * The lock is the `foehn_migrate_lock` option, with the time the run took it. A lock
 * older than {@see self::STALE_AFTER} seconds is stale: the run that took it was killed
 * before it could release it, and the next run takes it over.
 *
 * The lock is written with SQL, and not with `add_option()`. `add_option()` reads the
 * option, then writes it with `INSERT … ON DUPLICATE KEY UPDATE`, so two runs that read
 * at the same time both write it and both get `true`. `INSERT IGNORE` adds the row only
 * when it does not exist, and the database tells which run added it. A stale lock is
 * taken over with an `UPDATE` that also compares the old value, so only one run takes
 * it over.
 */
final readonly class MigrationLock
{
    public const string OPTION = 'foehn_migrate_lock';

    /** The age in seconds after which a lock is stale. */
    public const int STALE_AFTER = 3600;

    /**
     * Take the lock. False when another run holds it and it is not stale.
     */
    public function acquire(int $now): bool
    {
        $wpdb = WP::db();

        $added = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
            self::OPTION,
            (string) $now,
        ));

        if ($added === 1) {
            self::forget();

            return true;
        }

        $held = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            self::OPTION,
        ));

        // Released between the two queries: the other run finished, so try again later.
        if (!is_string($held)) {
            return false;
        }

        if (is_numeric($held) && ($now - (int) $held) < self::STALE_AFTER) {
            return false;
        }

        $taken = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
            (string) $now,
            self::OPTION,
            $held,
        ));

        self::forget();

        return $taken === 1;
    }

    /**
     * Release the lock.
     */
    public function release(): void
    {
        delete_option(self::OPTION);
    }

    /**
     * The writes bypass the options API, so remove what `get_option()` keeps of the option.
     */
    private static function forget(): void
    {
        wp_cache_delete(self::OPTION, 'options');
        /** @var array<string, bool>|false $notoptions */
        $notoptions = wp_cache_get('notoptions', 'options');

        if (is_array($notoptions) && array_key_exists(self::OPTION, $notoptions)) {
            unset($notoptions[self::OPTION]);
            wp_cache_set('notoptions', $notoptions, 'options');
        }
    }
}
