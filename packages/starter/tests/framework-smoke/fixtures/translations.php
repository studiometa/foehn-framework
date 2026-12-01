<?php

declare(strict_types=1);

/**
 * The strings of the `foehn` text domain, as a site prints them, for `TranslationsTest`.
 *
 * - no argument: in the locale of the request. The test sets it with a `locale` filter
 *   added before WordPress loads, as Polylang does.
 * - `switch <locale>`: after `switch_to_locale()`, which unloads every text domain.
 *   WordPress switches only to a language it has. The starter has no French core
 *   files, so the test adds the locale to the available languages before WordPress
 *   loads.
 *
 * The login error goes through the `login_errors` filter of `GenericLoginErrors`, which
 * the starter turns on. Prints one line of JSON, because `Site::wp()` hands back the last
 * line.
 */

/** @var list<string> $args */
if (($args[0] ?? '') === 'switch') {
    switch_to_locale($args[1] ?? 'fr_FR');
}

echo json_encode([
    'locale' => determine_locale(),
    'loading' => __('Loading…', 'foehn'),
    'error' => __('Unable to load this section.', 'foehn'),
    'login' => apply_filters('login_errors', ''),
], JSON_UNESCAPED_UNICODE);
