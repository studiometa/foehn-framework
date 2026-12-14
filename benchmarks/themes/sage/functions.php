<?php

/**
 * The benchmark's Sage theme: the starter's pages with Sage 11 and Acorn.
 *
 * This file is Sage's own functions.php, without the comments. The `sage`
 * scenario of the benchmark activates the theme. It renders the same HTML as
 * themes/php-baseline, themes/timber-baseline and the starter, so that the
 * scenarios compare the cost of each framework on the same pages.
 */

use App\Providers\ThemeServiceProvider;
use Roots\Acorn\Application;

if (!file_exists($composer = __DIR__ . '/vendor/autoload.php')) {
    wp_die(__('Error locating autoloader. Please run <code>composer install</code>.', 'sage'));
}

require $composer;

Application::configure()
    ->withProviders([
        ThemeServiceProvider::class,
    ])
    ->boot();

collect(['setup', 'filters'])->each(function ($file) {
    if (!locate_template($file = "app/{$file}.php", true, true)) {
        wp_die(sprintf(__('Error locating <code>%s</code> for inclusion.', 'sage'), $file));
    }
});
