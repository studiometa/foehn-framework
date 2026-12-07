<?php

declare(strict_types=1);

namespace Studiometa\Foehn\PageCache;

use Closure;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use UnexpectedValueException;

/**
 * Where a page cache is allowed to touch the filesystem, and how it lets go of a tree.
 *
 * Separate from {@see Store} because these are two different questions. Store answers
 * "what does a page cache keep"; this answers "which absolute paths may it write, and
 * what is left behind when it deletes one". The second question is the one with the
 * security consequence, so it gets its own small surface and its own tests.
 */
final readonly class CacheDirectory
{
    public string $root;

    public function __construct(string $root)
    {
        // Without its trailing slash, so that `$root . '/'` is the one separator every
        // containment check compares against.
        $this->root = rtrim($root, '/');
    }

    /**
     * An absolute path, if and only if it sits inside the root.
     *
     * Null rather than an exception: a path that fails this check is a request to
     * bypass the cache, and there is nobody to report an exception to halfway through
     * rendering a page.
     */
    public function resolve(string $relative): ?string
    {
        $path = rtrim((string) preg_replace('#/+#', '/', $this->root . '/' . $relative), '/');

        // Lexically first, because the file may not exist yet and realpath() cannot
        // resolve what has not been written.
        //
        // The separator in `$root . '/'` is load-bearing: without it a sibling
        // directory named `…-evil` would read as contained by `…`.
        if ($path !== $this->root && !str_starts_with($path, $this->root . '/')) {
            return null;
        }

        if (str_contains($path, '/../') || str_ends_with($path, '/..')) {
            return null;
        }

        // The root is inside itself, and has no parent inside the root to check.
        if ($path === $this->root) {
            return $path;
        }

        $parent = realpath(dirname($path));
        $root = realpath($this->root);

        // Neither resolving is the state of a cache nothing has written to yet.
        if ($parent === false || $root === false) {
            return $path;
        }

        // A symlink dropped into the tree is a path that looks contained and is not.
        // realpath() is the only thing that can tell.
        if ($parent !== $root && !str_starts_with($parent, $root . '/')) {
            return null;
        }

        return $path;
    }

    /**
     * Delete a directory and everything under it.
     *
     * Everything is removed — a headers sidecar, a temporary file a killed write left
     * behind — and only stored response bodies are counted. That is the one meaning a
     * deletion count has anywhere in this feature: an entry is a page plus, usually, a
     * sidecar, and WordPress sets a `Link:` header on nearly every response, so counting
     * files would report twice as many pages as the site has.
     *
     * Another request can write a page into the tree, or delete a file of it, while
     * this runs. A directory that is not empty at the end stays, with the new page in
     * it, which is the correct content; a file that is gone already is not counted.
     *
     * @return int Stored response bodies removed.
     */
    public function deleteTree(string $directory): int
    {
        if ($this->resolveAbsolute($directory) === null) {
            return 0;
        }

        $removed = 0;

        foreach ($this->walk($directory) as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                self::quietly(static fn(): bool => rmdir($entry->getPathname()));

                continue;
            }

            $body = CacheKey::isWritableFilename($entry->getFilename());

            if (self::quietly(static fn(): bool => unlink($entry->getPathname())) && $body) {
                $removed++;
            }
        }

        self::quietly(static fn(): bool => rmdir($directory));

        return $removed;
    }

    /**
     * Remove the directories a delete has just emptied, up to the root.
     *
     * Without this a purged site keeps the shape of every URL it ever cached, which is
     * a directory tree nobody asked for and a `find` nobody enjoys.
     */
    public function pruneUpwards(string $directory): void
    {
        $root = realpath($this->root);

        while ($root !== false && $directory !== $root && str_starts_with($directory, $root . '/')) {
            if (!$this->isEmpty($directory)) {
                return;
            }

            // A page written since the check keeps the directory, and everything above it.
            if (!self::quietly(static fn(): bool => rmdir($directory))) {
                return;
            }

            $directory = dirname($directory);
        }
    }

    public function isEmpty(string $directory): bool
    {
        if (!is_dir($directory)) {
            return false;
        }

        try {
            return !new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS)->valid();
        } catch (UnexpectedValueException) {
            // Deleted by another request since the check above.
            return false;
        }
    }

    /**
     * Every entry under a directory, deepest first — the order a tree collapses in.
     *
     * A generator, so an entry is read before the caller deletes it rather than a
     * whole tree being listed and then walked over holes.
     *
     * A directory that another request deletes while this walks it ends the walk: that
     * request is deleting what is left of it.
     *
     * @return iterable<SplFileInfo>
     */
    public function walk(string $directory): iterable
    {
        if (!is_dir($directory)) {
            return;
        }

        try {
            $entries = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );

            foreach ($entries as $entry) {
                if (!$entry instanceof SplFileInfo) {
                    continue;
                }

                yield $entry;
            }
        } catch (UnexpectedValueException) {
            return;
        }
    }

    /**
     * Run a filesystem call, and keep its warning from the error handler of the site.
     *
     * Every write and delete in the cache races with another request: a flush empties a
     * directory while a front request writes a page into it, two purges delete the same
     * file. The call returns false and every caller handles that. The warning that PHP
     * also emits is not an error of the site, but the site's error handler turns it into
     * an exception and an error tracker reports it. A temporary error handler takes the
     * warning instead, which is how Symfony Filesystem does it.
     *
     * @template T
     *
     * @param Closure(): T $operation
     *
     * @return T
     */
    public static function quietly(Closure $operation): mixed
    {
        set_error_handler(static fn(): bool => true);

        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * The containment check for a path that is already absolute.
     */
    private function resolveAbsolute(string $path): ?string
    {
        if ($path !== $this->root && !str_starts_with($path, $this->root . '/')) {
            return null;
        }

        return $this->resolve(substr($path, strlen($this->root) + 1));
    }
}
