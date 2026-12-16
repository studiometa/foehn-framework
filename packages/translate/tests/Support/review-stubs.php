<?php

declare(strict_types=1);

/**
 * The admin functions that the review tools call and the shared stubs do not have.
 */

if (!function_exists('wp_nonce_url')) {
    function wp_nonce_url(string $actionurl, string $action = '-1'): string
    {
        return $actionurl . '&_wpnonce=' . wp_create_nonce($action);
    }
}
