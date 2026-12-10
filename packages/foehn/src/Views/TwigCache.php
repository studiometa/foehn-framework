<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Views;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Studiometa\Foehn\Helpers\Quietly;
use UnexpectedValueException;

/**
 * The directory where Twig keeps the compiled templates, when `TimberConfig::$twigCache`
 * turns the cache on.
 *
 * Twig compiles each template to a PHP file one time and then loads that file. Twig
 * does not compare the file with its template when `WP_DEBUG` is off, so a template
 * that changes on the server is not seen until `wp foehn cache:clear` deletes the
 * directory. A deploy runs that command.
 */
final readonly class TwigCache
{
    private string $directory;

    /**
     * @param ?string $directory The cache directory. Null is `wp-content/cache/foehn/twig`,
     *        beside the page cache.
     */
    public function __construct(?string $directory = null)
    {
        $this->directory = rtrim($directory ?? self::contentDirectory(), '/');
    }

    private static function contentDirectory(): string
    {
        $base = defined('WP_CONTENT_DIR')
            ? rtrim((string) constant('WP_CONTENT_DIR'), '/') . '/cache'
            : sys_get_temp_dir();

        return $base . '/foehn/twig';
    }

    public function directory(): string
    {
        return $this->directory;
    }

    /**
     * The `timber/twig/environment/options` filter: give Twig the cache directory.
     *
     * Twig makes the directory when it writes the first compiled template.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function environmentOptions(array $options): array
    {
        $options['cache'] = $this->directory;

        return $options;
    }

    /**
     * Delete the directory and all the compiled templates in it.
     *
     * @return int The number of compiled templates deleted.
     */
    public function clear(): int
    {
        $directory = $this->directory;

        if (!is_dir($directory)) {
            return 0;
        }

        $removed = 0;

        try {
            $entries = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );

            foreach ($entries as $entry) {
                if (!$entry instanceof SplFileInfo) {
                    continue;
                }

                $path = $entry->getPathname();

                if ($entry->isDir() && !$entry->isLink()) {
                    Quietly::run(static fn(): bool => rmdir($path));

                    continue;
                }

                if (Quietly::run(static fn(): bool => unlink($path)) && $entry->getExtension() === 'php') {
                    $removed++;
                }
            }
        } catch (UnexpectedValueException) {
            // Another process deleted the directory while this one read it.
            return $removed;
        }

        Quietly::run(static fn(): bool => rmdir($directory));

        return $removed;
    }

    /**
     * Whether Twig can write the compiled templates.
     *
     * When the directory does not exist yet, Twig makes it, so the nearest parent that
     * exists must be writable.
     */
    public function isWritable(): bool
    {
        $path = $this->directory;

        while ($path !== '' && $path !== '/' && $path !== '.' && !file_exists($path)) {
            $path = dirname($path);
        }

        return is_dir($path) && is_writable($path);
    }
}
