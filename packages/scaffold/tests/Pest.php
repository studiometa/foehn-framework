<?php

declare(strict_types=1);

/**
 * A directory to scaffold into, cleaned up by the caller.
 *
 * The scaffold reads and writes real files, and merges them with git, so the
 * tests give it a real directory rather than a mocked filesystem.
 */
function scaffoldDirectory(string $prefix = 'project'): string
{
    $root = sys_get_temp_dir() . '/foehn-scaffold-tests/' . uniqid($prefix . '-', true);

    mkdir($root, 0o777, true);

    return $root;
}

/**
 * Write a file and the directories above it.
 */
function writeFile(string $path, string $contents): void
{
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0o777, true);
    }

    file_put_contents($path, $contents);
}

/**
 * Delete a directory and everything below it, symlinks included.
 */
function removeDirectory(string $directory): void
{
    if (is_link($directory)) {
        @unlink($directory);

        return;
    }

    if (!is_dir($directory)) {
        return;
    }

    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );

    foreach ($entries as $entry) {
        if ($entry->isLink() || !$entry->isDir()) {
            @unlink($entry->getPathname());

            continue;
        }

        @rmdir($entry->getPathname());
    }

    @rmdir($directory);
}
