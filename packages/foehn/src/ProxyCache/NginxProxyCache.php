<?php

declare(strict_types=1);

namespace Studiometa\Foehn\ProxyCache;

use Studiometa\Foehn\Helpers\Quietly;

/**
 * One nginx proxy cache zone on disk, with `levels=1:2`.
 *
 * nginx stores an entry in a file named after the MD5 of its key. With `levels=1:2`,
 * the first directory is the last character of the hash, and the second directory is
 * the two characters before it:
 *
 *     key  backend:9000/media/uploads/2016/06/photo.jpg
 *     md5  fd8fcb9e99fc7d44b6b7af92761d5545
 *     file <zone>/5/54/fd8fcb9e99fc7d44b6b7af92761d5545
 *
 * nginx OSS has no purge command. A missing file is a miss, so to delete the file is
 * to purge the entry. nginx keeps the entry in its shared memory until the next
 * request, which finds no file and goes to the upstream.
 */
final readonly class NginxProxyCache
{
    public string $directory;

    public function __construct(string $directory)
    {
        $this->directory = rtrim($directory, '/');
    }

    /**
     * The cache file of a key.
     */
    public function path(string $key): string
    {
        $hash = md5($key);

        return $this->directory . '/' . substr($hash, -1) . '/' . substr($hash, -3, 2) . '/' . $hash;
    }

    /**
     * Delete the cache file of a key.
     *
     * A file that is not there is not an error: nginx did not cache the object, or
     * another request purged it first. No warning and no exception, because a purge
     * that fails gives a stale image, not a broken request.
     */
    public function forget(string $key): void
    {
        $path = $this->path($key);

        Quietly::run(static fn(): bool => unlink($path));
    }
}
