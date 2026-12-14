<?php

/**
 * Benchmark probe, a must-use plugin.
 *
 * scenario.sh installs it for one request per URL, reads the header, and removes
 * it before the warm-up. It is never present while the load test runs.
 *
 * It says which theme rendered the page, whether the Føhn kernel class was ever
 * loaded, and how many files of the Føhn packages PHP included.
 */

declare(strict_types=1);

add_action(
    'template_redirect',
    static function (): void {
        $foehnFiles = array_filter(get_included_files(), static fn(string $file): bool => str_contains(
            $file,
            '/vendor/studiometa/foehn',
        ));

        header(sprintf(
            'X-Bench-Probe: theme=%s; kernel=%s; foehn-files=%d; advanced-cache=%s',
            get_stylesheet(),
            class_exists('Studiometa\\Foehn\\Kernel', false) ? 'loaded' : 'absent',
            count($foehnFiles),
            class_exists('Studiometa\\Foehn\\PageCache\\Server', false) ? 'loaded' : 'absent',
        ));
    },
    PHP_INT_MAX,
);
