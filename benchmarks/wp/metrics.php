<?php

/**
 * Benchmark metrics, a must-use plugin.
 *
 * The image carries it in /opt/bench/, outside WordPress, so it is off by
 * default. metrics.sh copies it to mu-plugins/00-bench-metrics.php for its own
 * pass, and removes it after. It is never present while run.sh measures.
 *
 * It sends one `X-Bench-Metrics` header with a JSON object, and writes nothing
 * to disk. Times are in milliseconds from `$_SERVER['REQUEST_TIME_FLOAT']`, the
 * time PHP-FPM accepted the request:
 *
 *   wp       start of wp-settings.php ($timestart of timer_start())
 *   mu       muplugins_loaded
 *   plugins  plugins_loaded
 *   theme    setup_theme -> after_setup_theme: the theme's functions.php
 *            (Kernel::boot() of Føhn)
 *   boot     after_setup_theme -> wp_loaded (Føhn's hooks on
 *            after_setup_theme and init run here)
 *   render   template_redirect -> shutdown
 *   total    -> shutdown
 *   self     the plugin's own work at shutdown, after `total`
 *
 * To send a header at shutdown, the plugin keeps the page in an output buffer:
 * WordPress flushes all buffers on `shutdown` at priority 1, and this plugin
 * runs first. A page served from a page cache before mu-plugins load (Føhn's
 * advanced-cache.php, or nginx) has no header: metrics.sh marks it "not
 * applicable".
 */

declare(strict_types=1);

(static function (): void {
    $start = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));
    $marks = ['loaded' => microtime(true)];
    $mark = static function (string $name) use (&$marks): void {
        $marks[$name] = microtime(true);
    };

    // Without a buffer, the headers leave with the first 4 KB of the page.
    ob_start();

    foreach (['muplugins_loaded', 'plugins_loaded', 'setup_theme', 'after_setup_theme', 'wp_loaded', 'template_redirect'] as $hook) {
        add_action($hook, static fn() => $mark($hook), PHP_INT_MIN);
    }

    add_action(
        'shutdown',
        static function () use (&$marks, $start): void {
            $end = microtime(true);
            $peakReal = memory_get_peak_usage(true);
            $peak = memory_get_peak_usage(false);
            $files = get_included_files();

            if (headers_sent()) {
                return;
            }

            $ms = static fn(?float $from, ?float $to): ?float => $from !== null && $to !== null
                ? round(($to - $from) * 1000, 3)
                : null;
            $at = static fn(string $name): ?float => $marks[$name] ?? null;

            // OPcache: how many of the included files were not in the cache.
            $opcache = 'off';
            if (function_exists('opcache_is_script_cached') && (bool) ini_get('opcache.enable')) {
                $uncached = 0;
                foreach ($files as $file) {
                    if (!opcache_is_script_cached($file)) {
                        $uncached++;
                    }
                }
                $opcache = $uncached === 0 ? 'hit' : 'miss:' . $uncached;
            }

            $wpStart = isset($GLOBALS['timestart']) && is_float($GLOBALS['timestart']) ? $GLOBALS['timestart'] : null;

            $metrics = [
                'total' => $ms($start, $end),
                'wp' => $ms($start, $wpStart),
                'mu' => $ms($start, $at('muplugins_loaded')),
                'plugins' => $ms($start, $at('plugins_loaded')),
                'theme' => $ms($at('setup_theme'), $at('after_setup_theme')),
                'boot' => $ms($at('after_setup_theme'), $at('wp_loaded')),
                'render' => $ms($at('template_redirect'), $end),
                'memPeakReal' => $peakReal,
                'memPeak' => $peak,
                'queries' => isset($GLOBALS['wpdb']) ? (int) $GLOBALS['wpdb']->num_queries : null,
                'files' => count($files),
                'opcache' => $opcache,
                'stylesheet' => function_exists('get_stylesheet') ? get_stylesheet() : null,
            ];
            // The plugin's own work at shutdown, after `total` stopped: the
            // OPcache check of each included file and this array.
            $metrics['self'] = $ms($end, microtime(true));

            header('X-Bench-Metrics: ' . json_encode($metrics, JSON_UNESCAPED_SLASHES));
        },
        PHP_INT_MIN,
    );
})();
