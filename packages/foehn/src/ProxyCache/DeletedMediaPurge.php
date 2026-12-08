<?php

declare(strict_types=1);

namespace Studiometa\Foehn\ProxyCache;

/**
 * Purge the files of a deleted attachment from the nginx proxy cache.
 *
 * nginx keeps a media file 30 days. Without this, a media that an editor deletes
 * continues to be served from `/wp-content/uploads/` until the entry expires.
 *
 * The keys are collected on `delete_attachment`, while the metadata is still there.
 * WordPress deletes the files after this hook, so the purge runs on `shutdown`: a purge
 * before the delete in the bucket lets a request put the old file back in the cache
 * for 30 more days.
 *
 * Only on delete. A crop or a rotate in the media library writes files with new names,
 * so their URLs are new and nginx has nothing to forget. The transforms of the image
 * are purged by `ImageCacheHooks`, through the transformer.
 *
 * Wired by the kernel when {@see UploadsProxyCache::enabled()} is true, as the page
 * cache is. There is nothing to add to `FoehnConfig::hooks`.
 */
final class DeletedMediaPurge
{
    /** @var list<string> */
    private array $objectKeys = [];

    private bool $scheduled = false;

    public function __construct(
        private readonly UploadsProxyCache $proxyCache,
    ) {}

    public function register(): void
    {
        add_action('delete_attachment', $this->collect(...));
    }

    /**
     * Keep the keys of the files of an attachment, and purge them at `shutdown`.
     */
    public function collect(int $attachmentId): void
    {
        $keys = self::objectKeys($attachmentId);

        if ($keys === []) {
            return;
        }

        $this->objectKeys = [...$this->objectKeys, ...$keys];

        if (!$this->scheduled) {
            add_action('shutdown', $this->purge(...));
            $this->scheduled = true;
        }
    }

    public function purge(): void
    {
        $keys = array_values(array_unique($this->objectKeys));
        $this->objectKeys = [];

        $this->proxyCache->forget($keys);
    }

    /**
     * The bucket keys of each file WordPress deletes with an attachment.
     *
     * The attached file (the `-scaled` file of a large image), the upload before it
     * was scaled (`original_image`), each intermediate size, and the files that an
     * edit in the media library kept as backups.
     *
     * @return list<string>
     */
    public static function objectKeys(int $attachmentId): array
    {
        $file = get_post_meta($attachmentId, '_wp_attached_file', true);

        if (!is_string($file) || $file === '' || str_contains($file, '..') || str_contains($file, '://')) {
            return [];
        }

        $directory = dirname(ltrim($file, '/'));
        $directory = $directory === '.' ? '' : $directory . '/';
        $names = [basename($file)];

        $metadata = wp_get_attachment_metadata($attachmentId);

        if (is_array($metadata)) {
            $names[] = $metadata['file'] ?? null;
            $names[] = $metadata['original_image'] ?? null;
            $names = [...$names, ...self::filesOf($metadata['sizes'] ?? null)];
        }

        $names = [...$names, ...self::filesOf(get_post_meta($attachmentId, '_wp_attachment_backup_sizes', true))];

        $keys = [];

        foreach ($names as $name) {
            if (!is_string($name) || $name === '') {
                continue;
            }

            $keys[] = 'uploads/' . $directory . basename($name);
        }

        return array_values(array_unique($keys));
    }

    /**
     * The `file` of each entry of a size list.
     *
     * @return list<mixed>
     */
    private static function filesOf(mixed $sizes): array
    {
        if (!is_array($sizes)) {
            return [];
        }

        $files = [];

        foreach ($sizes as $size) {
            $files[] = is_array($size) ? $size['file'] ?? null : null;
        }

        return $files;
    }
}
