<?php

/**
 * Load WordPress for one of the installed projects, in the global scope.
 *
 * A benchmark file sets `$foehnBenchProject` (`starter` or `demo`) and requires
 * this file at its top level. PHPBench requires each benchmark file in the global
 * scope of the process that runs it, and wp-settings.php needs that scope: its
 * variables are globals. A `require` in a method would make them local.
 *
 * The theme's functions.php boots the Føhn kernel, as in production. WordPress
 * runs `after_setup_theme`, `init` and `wp_loaded`, so discovery has run and
 * applied once when the benchmark starts. Nothing here calls `wp()`: there is no
 * main query and no template is rendered.
 */

declare(strict_types=1);

if (!isset($foehnBenchProject) || !in_array($foehnBenchProject, ['starter', 'demo'], true)) {
    fwrite(STDERR, "load-wordpress.php: set \$foehnBenchProject to 'starter' or 'demo' first.\n");
    exit(1);
}

// wp-config.php reads $_ENV first. container.sh made one database per project.
$_ENV['DB_NAME'] = $foehnBenchProject;
$_ENV['WP_HOME'] = 'http://127.0.0.1';
$_ENV['WP_SITEURL'] = 'http://127.0.0.1/wp';

// A front-end request for the home page, as far as WordPress can tell in the CLI.
$_SERVER['HTTP_HOST'] = '127.0.0.1';
$_SERVER['SERVER_NAME'] = '127.0.0.1';
$_SERVER['SERVER_PORT'] = '80';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

define('WP_USE_THEMES', false);

require '/bench/' . $foehnBenchProject . '/web/wp/wp-load.php';
