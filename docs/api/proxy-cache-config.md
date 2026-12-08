# ProxyCacheConfig

Configuration of the purge of the nginx proxy cache in front of the uploads bucket. Write it in `app/proxy-cache.config.php`, or in `app/proxy-cache.production.config.php` to use it in production only.

nginx keeps a media file and an image transform 30 days in its proxy cache. When an editor deletes a media, or when `ImageCacheHooks` forgets the transforms of an image, Føhn deletes the objects in the bucket, but nginx continues to serve its copy. With a `directory`, Føhn also deletes the cache file of each object. nginx OSS has no purge command: a missing cache file is a miss, and the next request goes to the bucket.

## Signature

```php
<?php

namespace Studiometa\Foehn\Config;

final readonly class ProxyCacheConfig
{
    public function __construct(
        public ?string $directory = null,
    ) {}
}
```

## Constructor parameters

| Parameter   | Type      | Default | Description                                                               |
| ----------- | --------- | ------- | ------------------------------------------------------------------------- |
| `directory` | `?string` | `null`  | The path of the zone, as in `proxy_cache_path`. `null` or `''`: no purge. |

## Usage

```php
<?php
// app/proxy-cache.production.config.php

use Studiometa\Foehn\Config\ProxyCacheConfig;

return new ProxyCacheConfig(directory: '/var/cache/nginx/uploads');
```

`/var/cache/nginx/uploads` is the zone of the [runtime image](/guide/docker-image#media-and-image-transforms). The starter ships this file.

The purge is off while the uploads are on local disk. Føhn purges only when `S3_UPLOADS_BUCKET` gives a bucket: with the uploads on local disk, nginx serves the files from the disk, and there is no proxy cache in front of them.

The nginx rules must agree with Føhn:

- the key is `proxy_cache_key $proxy_host$uri;`;
- the zone has `levels=1:2`;
- PHP can delete the files of the zone: the nginx workers and PHP-FPM run as the same user.

A purge that fails is silent. See [Purge of the nginx cache](/guide/images#purge-of-the-nginx-cache) for the reasons and the order of the steps.

## Related

- [Guide: Images](/guide/images#purge-of-the-nginx-cache)
- [Guide: Uploads](/guide/uploads)
- [Guide: Configuration](/guide/configuration)
