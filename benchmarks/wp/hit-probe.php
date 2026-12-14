<?php

/**
 * Benchmark hit probe, an `auto_prepend_file`.
 *
 * scenario.sh turns it on for a few requests in the scenarios where PHP serves
 * the page cache (`foehn-page-cache-php`, `wpsc-php`), and turns it off before
 * the load test. It writes one line per request: what PHP loaded before it sent
 * the page. A shutdown function runs after `exit()` too, so it also sees a page
 * that a drop-in sends before WordPress loads.
 *
 * A line in this log is also the proof that PHP-FPM, and not nginx, answered.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'fpm-fcgi' || str_starts_with((string) ($_SERVER['REQUEST_URI'] ?? ''), '/healthcheck')) {
    return;
}

register_shutdown_function(static function (): void {
    $files = get_included_files();
    $count = static fn(string $needle): int => count(array_filter(
        $files,
        static fn(string $file): bool => str_contains($file, $needle),
    ));

    file_put_contents('/tmp/bench-hit-probe.log', sprintf(
        "%s files=%d wp-includes=%d vendor=%d foehn=%d wp-super-cache=%d theme=%d class-WP=%s foehn-kernel=%s memory=%dKB\n",
        $_SERVER['REQUEST_URI'] ?? '-',
        count($files) - 1,
        $count('/wp/wp-includes/'),
        $count('/vendor/'),
        $count('/vendor/studiometa/foehn'),
        $count('/plugins/wp-super-cache/'),
        $count('/app/theme/'),
        class_exists('WP', false) ? 'loaded' : 'absent',
        class_exists('Studiometa\\Foehn\\Kernel', false) ? 'loaded' : 'absent',
        intdiv(memory_get_peak_usage(), 1024),
    ), FILE_APPEND | LOCK_EX);
});
