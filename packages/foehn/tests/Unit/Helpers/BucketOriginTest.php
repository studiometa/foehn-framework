<?php

declare(strict_types=1);

use Studiometa\Foehn\Helpers\BucketOrigin;

describe('BucketOrigin', function () {
    afterEach(function () {
        pageCacheBucketEnv();
    });

    it('puts the bucket in the path when the endpoint is path-style, as RustFS is', function () {
        pageCacheBucketEnv([
            'S3_UPLOADS_BUCKET' => 'uploads',
            'S3_UPLOADS_ENDPOINT' => 'http://rustfs:9000',
            'S3_UPLOADS_PATH_STYLE' => 'true',
        ]);

        expect(BucketOrigin::fromEnvironment()?->toArray())->toBe([
            'scheme' => 'http',
            'host' => 'rustfs:9000',
            'prefix' => '/uploads',
            'resolver' => '1.1.1.1 8.8.8.8',
        ]);
    });

    it('puts the bucket in the hostname otherwise, as Tigris and OVH are', function () {
        pageCacheBucketEnv([
            'S3_UPLOADS_BUCKET' => 'site',
            'S3_UPLOADS_ENDPOINT' => 'https://fly.storage.tigris.dev/',
            'S3_UPLOADS_PROXY_RESOLVER' => '[fdaa::3]',
        ]);

        expect(BucketOrigin::fromEnvironment()?->toArray())->toBe([
            'scheme' => 'https',
            'host' => 'site.fly.storage.tigris.dev',
            'prefix' => '',
            'resolver' => '[fdaa::3]',
        ]);
    });

    it('goes through the proxy host when one is set, as the uploads proxy does', function () {
        pageCacheBucketEnv([
            'S3_UPLOADS_BUCKET' => 'site',
            'S3_UPLOADS_ENDPOINT' => 'https://s3.example.com',
            'S3_UPLOADS_PROXY_HOST' => 'cdn.example.com',
        ]);

        expect(BucketOrigin::fromEnvironment()?->toArray())->toMatchArray([
            'scheme' => 'https',
            'host' => 'cdn.example.com',
            'prefix' => '',
        ]);
    });

    it('has no origin without a bucket, or without a way to reach it', function (array $variables) {
        pageCacheBucketEnv($variables);

        expect(BucketOrigin::fromEnvironment())->toBeNull();
    })->with([
        'no bucket' => [['S3_UPLOADS_ENDPOINT' => 'https://s3.example.com']],
        'no endpoint and no proxy host' => [['S3_UPLOADS_BUCKET' => 'site']],
    ]);

    it('has no origin for a value that would end an nginx directive', function (array $variables) {
        pageCacheBucketEnv(['S3_UPLOADS_BUCKET' => 'site', ...$variables]);

        expect(BucketOrigin::fromEnvironment())->toBeNull();
    })->with([
        'a semicolon in the host' => [['S3_UPLOADS_PROXY_HOST' => 'cdn.example.com; return 200']],
        'a variable in the resolver' => [[
            'S3_UPLOADS_ENDPOINT' => 'https://s3.example.com',
            'S3_UPLOADS_PROXY_RESOLVER' => '$host',
        ]],
        'a scheme nginx cannot proxy to' => [[
            'S3_UPLOADS_PROXY_HOST' => 'cdn.example.com',
            'S3_UPLOADS_PROXY_SCHEME' => 'ftp',
        ]],
    ]);

    // The fixtures follow the cache files that a real nginx 1.27 wrote for
    // `$proxy_host$uri`: `backend:9000` for an upstream on port 9000, and `backend`
    // for an upstream on port 80.
    it('keeps the port that nginx keeps in $proxy_host', function () {
        pageCacheBucketEnv([
            'S3_UPLOADS_BUCKET' => 'media',
            'S3_UPLOADS_ENDPOINT' => 'http://rustfs:9000',
            'S3_UPLOADS_PATH_STYLE' => 'true',
        ]);

        expect(BucketOrigin::fromEnvironment()?->proxyCacheKey('uploads/2016/06/photo.jpg'))
            ->toBe('rustfs:9000/media/uploads/2016/06/photo.jpg');
    });

    it('removes the default port of the scheme, as nginx does', function (string $endpoint, string $key) {
        pageCacheBucketEnv(['S3_UPLOADS_BUCKET' => 'site', 'S3_UPLOADS_ENDPOINT' => $endpoint]);

        expect(BucketOrigin::fromEnvironment()?->proxyCacheKey('cache/glide/a.jpg/600x--'))->toBe($key);
    })->with([
        'https on 443' => ['https://s3.example.com:443', 'site.s3.example.com/cache/glide/a.jpg/600x--'],
        'http on 80' => ['http://s3.example.com:80', 'site.s3.example.com/cache/glide/a.jpg/600x--'],
        'https on 80 keeps it' => ['https://s3.example.com:80', 'site.s3.example.com:80/cache/glide/a.jpg/600x--'],
    ]);

    it('puts the bucket in the host of the key when the endpoint is virtual-hosted', function () {
        pageCacheBucketEnv(['S3_UPLOADS_BUCKET' => 'site', 'S3_UPLOADS_ENDPOINT' => 'https://fly.storage.tigris.dev']);

        expect(BucketOrigin::fromEnvironment()?->proxyCacheKey('uploads/2016/06/photo.jpg'))
            ->toBe('site.fly.storage.tigris.dev/uploads/2016/06/photo.jpg');
    });

    it('uses the proxy host in the key when one is set', function () {
        pageCacheBucketEnv([
            'S3_UPLOADS_BUCKET' => 'site',
            'S3_UPLOADS_ENDPOINT' => 'https://s3.example.com',
            'S3_UPLOADS_PROXY_HOST' => 'cdn.example.com:8443',
        ]);

        expect(BucketOrigin::fromEnvironment()?->proxyCacheKey('uploads/a.jpg'))
            ->toBe('cdn.example.com:8443/uploads/a.jpg');
    });
});
