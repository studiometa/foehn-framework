<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\ProxyCacheConfig;
use Studiometa\Foehn\Helpers\BucketOrigin;
use Studiometa\Foehn\Kernel;
use Studiometa\Foehn\ProxyCache\DeletedMediaPurge;
use Studiometa\Foehn\ProxyCache\NginxProxyCache;
use Studiometa\Foehn\ProxyCache\UploadsProxyCache;

/**
 * The purge of a deleted media from the nginx proxy cache, in a real WordPress.
 *
 * Run by `ProxyCachePurgeTest` through `wp eval-file`. Prints one line of JSON. The
 * starter reads its `ProxyCacheConfig` in production only, and its uploads stay on
 * local disk, so this run gives a bucket and a zone of its own. The nginx cache files
 * are written here, as nginx writes them.
 */

putenv('S3_UPLOADS_BUCKET=smoke');
putenv('S3_UPLOADS_ENDPOINT=http://rustfs:9000');
putenv('S3_UPLOADS_PATH_STYLE=true');

$zone = sys_get_temp_dir() . '/foehn-smoke-proxy-cache-' . uniqid();
$cache = new NginxProxyCache($zone);
$origin = BucketOrigin::fromEnvironment();

$id = wp_insert_attachment([
    'post_mime_type' => 'image/jpeg',
    'post_title' => 'photo',
    'post_status' => 'inherit',
], 'foehn-smoke/photo-scaled.jpg');

wp_update_attachment_metadata($id, [
    'file' => 'foehn-smoke/photo-scaled.jpg',
    'original_image' => 'photo.jpg',
    'sizes' => ['thumbnail' => ['file' => 'photo-150x150.jpg']],
]);

$keys = DeletedMediaPurge::objectKeys($id);
$files = [];

foreach ($keys as $key) {
    $file = $cache->path($origin?->proxyCacheKey($key) ?? '');
    mkdir(dirname($file), 0o777, true);
    file_put_contents($file, 'cached');
    $files[] = $file;
}

$exists = static fn(): array => array_map(file_exists(...), $files);

new DeletedMediaPurge(new UploadsProxyCache(new ProxyCacheConfig(directory: $zone)))->register();

wp_delete_attachment($id, true);
$afterDelete = $exists();

do_action('shutdown');
$afterShutdown = $exists();

exec('rm -rf ' . escapeshellarg($zone));

echo json_encode([
    'keys' => $keys,
    'afterDelete' => $afterDelete,
    'afterShutdown' => $afterShutdown,
    'directory' => Kernel::container()->get(ProxyCacheConfig::class)->directory,
]);
