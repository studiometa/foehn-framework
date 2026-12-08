<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Errors;

use Studiometa\Foehn\Assets\ViteManifest;
use Studiometa\Foehn\Config\ErrorsConfig;

/**
 * Prints the browser error collector (`resources/js/browser-errors.js`) inline, early
 * in `wp_head`, so it catches the errors of the first scripts of the page.
 *
 * Only when `ErrorsConfig::recordsBrowserErrors()` is true, and not while the Vite dev
 * server runs (`dist/hot` exists): the Vite log of `@studiometa/foehn-vite-plugin`
 * covers development. It does not need Vite: a theme without a build prints it too,
 * with no build id.
 */
final readonly class BrowserErrorScript
{
    public const string SOURCE = __DIR__ . '/../../resources/js/browser-errors.js';

    public function __construct(
        private ErrorsConfig $config,
    ) {}

    public function register(): void
    {
        if (!$this->config->recordsBrowserErrors()) {
            return;
        }

        add_action('wp_head', $this->print(...), 1);
    }

    /**
     * Print the collector. Public because it is an action callback.
     */
    public function print(): void
    {
        $manifest = ViteManifest::fromTheme();

        if ($manifest->isDevServer() || !is_file(self::SOURCE)) {
            return;
        }

        // Without the leading comment, which explains the file and not the page, and
        // without indentation: the file has no multi-line string, so this is safe.
        $source = preg_replace(['~^/\*\*.*?\*/\s*~s', '~^\s+~m'], '', (string) file_get_contents(self::SOURCE));

        wp_print_inline_script_tag(trim((string) $source), [
            'id' => 'foehn-browser-errors',
            'data-endpoint' => rest_url('foehn/v1/browser-errors'),
            'data-build' => $manifest->buildId() ?? '',
        ]);
    }
}
