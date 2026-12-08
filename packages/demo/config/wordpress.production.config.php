<?php

declare(strict_types=1);

/**
 * WordPress constants for production, loaded by the generated wp-config.php.
 *
 * The page cache is on in production only (theme/app/page-cache.config.php). A
 * prefetch is then a hit on a stored file, so the browser can prefetch a link when
 * the pointer stays on it (`moderate`), not only when the visitor presses on it
 * (`conservative`, the WordPress default). A value in .env does not work here:
 * WordPress reads it with getenv(), and .env is loaded without putenv().
 *
 * See https://studiometa.github.io/foehn-framework/guide/page-cache#speculative-loading
 */
define('WP_SPECULATIVE_LOADING_DEFAULT_EAGERNESS', 'moderate');
