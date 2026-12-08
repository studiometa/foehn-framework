<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\ProxyCacheConfig;
use Studiometa\Foehn\ProxyCache\UploadsProxyCache;

describe('UploadsProxyCache', function () {
    beforeEach(function () {
        $this->root = sys_get_temp_dir() . '/foehn-proxy-cache-' . uniqid();
        mkdir($this->root, 0o777, true);
        pageCacheBucketEnv([
            'S3_UPLOADS_BUCKET' => 'media',
            'S3_UPLOADS_ENDPOINT' => 'http://rustfs:9000',
            'S3_UPLOADS_PATH_STYLE' => 'true',
        ]);
    });

    afterEach(function () {
        pageCacheBucketEnv();
        removeTestDirectory($this->root);
    });

    it('purges the cache file of each object, under the key nginx gives it', function () {
        $media = proxyCacheEntry($this->root, 'rustfs:9000/media/uploads/2016/06/photo.jpg');
        $other = proxyCacheEntry($this->root, 'rustfs:9000/media/uploads/2016/06/other.jpg');

        new UploadsProxyCache(new ProxyCacheConfig(directory: $this->root))->forget(['uploads/2016/06/photo.jpg']);

        expect(file_exists($media))->toBeFalse();
        expect(file_exists($other))->toBeTrue();
    });

    it('is on with a directory and a bucket', function () {
        expect(new UploadsProxyCache(new ProxyCacheConfig(directory: $this->root))->enabled())->toBeTrue();
    });

    it('does nothing without a directory', function () {
        $media = proxyCacheEntry($this->root, 'rustfs:9000/media/uploads/a.jpg');
        $cache = new UploadsProxyCache(new ProxyCacheConfig());

        $cache->forget(['uploads/a.jpg']);

        expect($cache->enabled())->toBeFalse();
        expect(file_exists($media))->toBeTrue();
    });

    // Uploads on local disk have no nginx proxy cache in front of them.
    it('does nothing without a bucket', function () {
        pageCacheBucketEnv();
        $cache = new UploadsProxyCache(new ProxyCacheConfig(directory: $this->root));

        expect($cache->enabled())->toBeFalse();
        withoutWarnings(static fn() => $cache->forget(['uploads/a.jpg']));
    });
});
