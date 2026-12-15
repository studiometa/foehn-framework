<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Strings;

use Studiometa\Foehn\Translate\PhpFile;

/**
 * The `.l10n.php` translation file of WordPress 6.5: an array with the headers, in lowercase, and the
 * `messages`, by `context EOT singular`. The forms of a plural are joined with NUL.
 */
final class L10nFile
{
    /**
     * @param array<string, string> $headers
     * @param array<string, string> $messages
     */
    public static function write(string $path, array $headers, array $messages): void
    {
        PhpFile::write($path, [...$headers, 'messages' => $messages]);
    }

    /**
     * Make WordPress find the new file: it keeps the list of the files of a directory in the object cache.
     *
     * The key is the one of `WP_Textdomain_Registry`: the MD5 of the directory with a trailing slash.
     */
    public static function forget(string $directory): void
    {
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete(md5(rtrim($directory, '/') . '/'), 'translation_files');
        }
    }
}
