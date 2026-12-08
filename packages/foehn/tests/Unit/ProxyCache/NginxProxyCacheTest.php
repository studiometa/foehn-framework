<?php

declare(strict_types=1);

use Studiometa\Foehn\ProxyCache\NginxProxyCache;

describe('NginxProxyCache', function () {
    beforeEach(function () {
        $this->root = sys_get_temp_dir() . '/foehn-proxy-cache-' . uniqid();
        mkdir($this->root, 0o777, true);
    });

    afterEach(function () {
        removeTestDirectory($this->root);
    });

    // These are the cache files that nginx 1.27 wrote, with `levels=1:2` and
    // `proxy_cache_key $proxy_host$uri;`, for an upstream on port 9000 and an
    // upstream on port 80. nginx wrote the key in the file header (`KEY: …`).
    it('finds the file that nginx writes for a key', function (string $key, string $file) {
        expect(new NginxProxyCache('/var/cache/nginx/uploads/')->path($key))->toBe('/var/cache/nginx/uploads/' . $file);
    })->with([
        'a media, path-style, port 9000' => [
            'backend:9000/media/uploads/2016/06/photo.jpg',
            '5/54/fd8fcb9e99fc7d44b6b7af92761d5545',
        ],
        'a transform, port 80' => [
            'backend/cache/glide/2016/06/photo.jpg/600x400-crop-webp',
            '2/4b/e4d7036e61a090cc6e111976708c84b2',
        ],
    ]);

    it('deletes the cache file of a key', function () {
        $cache = new NginxProxyCache($this->root);
        $file = $cache->path('backend/uploads/a.jpg');
        mkdir(dirname($file), 0o777, true);
        file_put_contents($file, 'cached');

        $cache->forget('backend/uploads/a.jpg');

        expect(file_exists($file))->toBeFalse();
    });

    // nginx did not cache the object, or another request purged it first.
    it('ignores a key that has no cache file, with no warning', function () {
        withoutWarnings(fn() => new NginxProxyCache($this->root)->forget('backend/uploads/missing.jpg'));

        expect(true)->toBeTrue();
    });

    it('ignores a zone that does not exist, with no warning', function () {
        withoutWarnings(static fn() => new NginxProxyCache('/nonexistent/foehn-zone')->forget('backend/uploads/a.jpg'));

        expect(true)->toBeTrue();
    });
});
