<?php

declare(strict_types=1);

/**
 * The site boots, serves its pages and runs the theme of this project.
 *
 * Needs a started ddev project: `ddev start`, then `composer test:smoke`. The unit tests
 * run against WordPress function stubs, so they pass even when WordPress cannot boot.
 * This test asks the real site. `wp foehn smoke` requests the pages Føhn finds; add a
 * test here for a page it does not find, such as a URL with a parameter.
 */

/**
 * Run a WP-CLI command in the ddev web container and return the last line it printed.
 */
function smokeWp(string $command): string
{
    $output = [];
    $status = 0;

    exec('ddev exec ' . escapeshellarg('cd /var/www/html && wp ' . $command) . ' 2>/dev/null', $output, $status);

    expect($status)->toBe(0, "`ddev exec wp {$command}` failed. Is ddev started?");

    $lines = array_values(array_filter(
        array_map('trim', $output),
        static fn(string $line): bool => $line !== '' && !str_contains($line, 'Deprecated'),
    ));

    return $lines === [] ? '' : $lines[array_key_last($lines)];
}

it('serves the pages of the site with no PHP error', function () {
    // `wp foehn smoke` requests the home page, the archives, one post of each post type,
    // one term of each taxonomy and the routes of the theme, and fails on a status of
    // 500 or more and on any warning PHP recorded, shown on the page or not.
    $output = [];
    $status = 0;

    exec('ddev exec ' . escapeshellarg('cd /var/www/html && wp foehn smoke') . ' 2>&1', $output, $status);

    expect($status)->toBe(0, implode("\n", $output));
});

it('runs the theme of this project', function () {
    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/composer.json'), true);

    expect(smokeWp('option get stylesheet'))->toBe($composer['extra']['foehn']['theme-name']);
});
