<?php

declare(strict_types=1);

/**
 * A mu-plugin that `SignedRequestTest` installs: the page `/foehn-smoke-signed-error/`
 * throws an exception that nothing catches, so the error recorder records it when it runs.
 */
add_action('template_redirect', static function (): void {
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);

    if ($path === '/foehn-smoke-signed-error/') {
        throw new RuntimeException('Signed request smoke error');
    }
});
