<?php

/**
 * WordPress constants for static analysis.
 *
 * `php-stubs/wordpress-stubs` declares the functions and classes of WordPress, not the
 * constants that `wp_initial_constants()` and `wp-includes/wp-db.php` define at runtime.
 * Mago reads this file from `vendor/studiometa/foehn/stubs/` in a project, so theme code
 * can use them. It is never loaded at runtime.
 */

const MINUTE_IN_SECONDS = 60;
const HOUR_IN_SECONDS = 3600;
const DAY_IN_SECONDS = 86400;
const WEEK_IN_SECONDS = 604800;
const MONTH_IN_SECONDS = 2592000;
const YEAR_IN_SECONDS = 31536000;

const OBJECT = 'OBJECT';
const OBJECT_K = 'OBJECT_K';
const ARRAY_A = 'ARRAY_A';
const ARRAY_N = 'ARRAY_N';
