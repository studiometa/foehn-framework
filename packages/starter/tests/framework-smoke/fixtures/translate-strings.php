<?php

declare(strict_types=1);

/**
 * The strings of the `starter-theme` text domain, as a site prints them in a locale, for
 * `TranslateStringsTest`, through `wp eval-file`.
 *
 * - `installed`: 1 when studiometa/foehn-translate is installed, else 0.
 * - `strings`: three strings in the locale of the request. The test sets the locale with a `locale` filter
 *   added before WordPress loads, as Polylang does.
 * - `files`: the translation files and the memory files that the command wrote, as JSON.
 * - `forget-themes`: removes the translation files of the theme and keeps the memory.
 * - `teardown`: removes them all.
 *
 * Prints one line, because `Site::wp()` hands back the last line.
 */

use Studiometa\Foehn\Translate\Config\TranslationConfig;

/** @var list<string> $args */
if (($args[0] ?? '') === 'installed') {
    echo class_exists(TranslationConfig::class) ? 1 : 0;

    return;
}

$files = array_merge(
    glob(WP_LANG_DIR . '/themes/starter-theme-*.l10n.php') ?: [],
    glob(WP_LANG_DIR . '/foehn-translate/*') ?: [],
);

switch ($args[0] ?? '') {
    case 'files':
        echo json_encode(array_map('basename', $files));

        break;
    case 'forget-themes':
        foreach (glob(WP_LANG_DIR . '/themes/starter-theme-*.l10n.php') ?: [] as $file) {
            unlink($file);
        }

        echo 'done';

        break;
    case 'teardown':
        foreach ($files as $file) {
            unlink($file);
        }

        if (is_dir(WP_LANG_DIR . '/foehn-translate')) {
            rmdir(WP_LANG_DIR . '/foehn-translate');
        }

        echo 'done';

        break;
    case 'strings':
        echo json_encode([
            'locale' => determine_locale(),
            'missing' => __('Page not found', 'starter-theme'),
            'plural' => sprintf(_n('%d result found.', '%d results found.', 3, 'starter-theme'), 3),
            'placeholder' => sprintf(__('by %s', 'starter-theme'), 'Ada'),
        ], JSON_UNESCAPED_UNICODE);

        break;
}
