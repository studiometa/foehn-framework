<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translations;

/**
 * The translations of a Composer package, in `<directory>/<domain>-<locale>.mo`, or in
 * `<directory>/<domain>-<locale>.l10n.php`, the faster format of WordPress 6.5.
 *
 * A project can replace them: when `WP_LANG_DIR/plugins/<domain>-<locale>.mo` or
 * `.l10n.php` is readable, the package loads that file and not its own.
 *
 * `load_textdomain()` takes the `.mo` path and reads the `.l10n.php` file next to it
 * first, when there is one. So a locale that has only a `.l10n.php` file loads through
 * the path of the `.mo` file that does not exist.
 *
 * `load_plugin_textdomain()` does not fit a package: it reads a path relative to the
 * plugins directory, and a package is in `vendor/`. So the package loads its `.mo` file
 * with `load_textdomain()`, for the locale of the request.
 *
 * Load on `init`, the hook WordPress wants translations loaded on, and again on
 * `change_locale`: `switch_to_locale()` unloads every text domain, and only finds again
 * those in the languages directory of WordPress.
 *
 * A locale without a `.mo` or `.l10n.php` file loads nothing, and the strings stay in English.
 */
final readonly class TextDomain
{
    public function __construct(
        public string $domain,
        public string $directory,
    ) {}

    /**
     * Load the translations on `init` and on each `change_locale`.
     */
    public function register(): void
    {
        add_action('init', fn() => $this->load());
        add_action('change_locale', fn(string $locale) => $this->load($locale));
    }

    /**
     * Load the translations of a locale, the locale of the request by default.
     */
    public function load(?string $locale = null): bool
    {
        $locale ??= determine_locale();
        $file = $this->projectFile($locale);

        if (!self::isReadable($file)) {
            $file = $this->file($locale);
        }

        if (!self::isReadable($file)) {
            return false;
        }

        return load_textdomain($this->domain, $file, $locale);
    }

    /**
     * Whether a `.mo` file, or the `.l10n.php` file next to it, is readable.
     */
    private static function isReadable(string $mofile): bool
    {
        return is_readable($mofile) || is_readable(substr($mofile, 0, -3) . '.l10n.php');
    }

    /**
     * The `.mo` file of a locale, in the package.
     */
    public function file(string $locale): string
    {
        return sprintf('%s/%s-%s.mo', rtrim($this->directory, '/'), $this->domain, $locale);
    }

    /**
     * The `.mo` file of a locale that a project puts in the languages directory of WordPress.
     */
    public function projectFile(string $locale): string
    {
        return sprintf('%s/plugins/%s-%s.mo', WP_LANG_DIR, $this->domain, $locale);
    }
}
