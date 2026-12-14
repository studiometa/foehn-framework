<?php

/**
 * WP Super Cache: "Caching On (Recommended)" on the Easy tab, as an admin.
 *
 * scenario.sh runs it with `wp eval-file` for the `wpsc-php` scenario. It runs
 * the plugin's own form handler with the values of the Easy tab, then renders
 * the settings page once, as an admin who opens it does: that page writes
 * `$wp_cache_slash_check` and `$wp_cache_home_path`, and without them PHP never
 * serves a stored page. Nothing else is changed: Simple mode (files served by
 * PHP, no mod_rewrite rules), no compression, the plugin's defaults.
 */

declare(strict_types=1);

require_once ABSPATH . 'wp-admin/includes/admin.php';

$admin = get_user_by('login', 'admin');

if (!$admin instanceof WP_User) {
    WP_CLI::error('No `admin` user.');
}

wp_set_current_user($admin->ID);

$_POST = ['action' => 'easysetup', 'wp_cache_easy_on' => '1'];
$_REQUEST = $_POST + ['_wpnonce' => wp_create_nonce('wp-cache')];

wp_cache_manager_updates();

ob_start();
wp_cache_manager();
ob_end_clean();
