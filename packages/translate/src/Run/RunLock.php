<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Run;

use Studiometa\Foehn\Helpers\WP;

/**
 * Stops a second translation run while one runs.
 *
 * It is the lock of `MigrationLock` of studiometa/foehn, with its own option, `foehn_translate_lock`. The
 * value of the option is a token, `<time>:<random>`. `INSERT IGNORE` adds the row only when it does not
 * exist, and the database tells which run added it, which `add_option()` cannot do. A lock older than
 * {@see self::STALE_AFTER} seconds is stale: the run that took it was killed. The next run takes it
 * over with an `UPDATE` that also compares the old value, so only one run takes it. A run releases the
 * lock only while the option still has its own token.
 */
final readonly class RunLock
{
    public const string OPTION = 'foehn_translate_lock';

    /** The age in seconds after which a lock is stale. */
    public const int STALE_AFTER = 1800;

    /**
     * Take the lock. The token to release it with, or null when another run holds it and it is not stale.
     */
    public function acquire(int $now): ?string
    {
        $wpdb = WP::db();
        $token = $now . ':' . bin2hex(random_bytes(8));

        $added = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
            self::OPTION,
            $token,
        ));

        if ($added === 1) {
            self::forget();

            return $token;
        }

        $held = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            self::OPTION,
        ));

        // Released between the two queries: the other run finished, so try again later.
        if (!is_string($held)) {
            return null;
        }

        $since = explode(':', $held, 2)[0];

        if (is_numeric($since) && ($now - (int) $since) < self::STALE_AFTER) {
            return null;
        }

        $taken = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
            $token,
            self::OPTION,
            $held,
        ));

        self::forget();

        return $taken === 1 ? $token : null;
    }

    /**
     * Release the lock, when it still holds the token of this run.
     */
    public function release(#[\SensitiveParameter] string $token): void
    {
        $wpdb = WP::db();

        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
            self::OPTION,
            $token,
        ));

        self::forget();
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
