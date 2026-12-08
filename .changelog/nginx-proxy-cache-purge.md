### Added

- Føhn can purge the nginx proxy cache in front of the uploads bucket. Give the directory of the zone in `app/proxy-cache.production.config.php` with `new ProxyCacheConfig(directory: '/var/cache/nginx/uploads')`. Then `GlideTransformer::forget()` deletes the nginx cache files of the transforms after it deletes them in the bucket, and a deleted media leaves the nginx cache at the end of the request. Without this, nginx served the old objects for up to 30 days. The starter and the demo set it in production.

### Changed

- The runtime image keys the nginx cache of `/wp-content/uploads/` and `/_image/` on `$proxy_host$uri` (before: `$scheme$proxy_host$uri` for `/_image/`, and the default key for the media). A project with its own nginx rules for these paths must use `proxy_cache_key $proxy_host$uri;`, a zone with `levels=1:2`, and `rewrite … break` with a `proxy_pass` without a URI, so that Føhn finds the cache files. The first request for each object after the update goes to the bucket again.
- In the runtime image, the nginx workers run as `application`, the user of PHP-FPM, so PHP can delete the nginx cache files.
- **Breaking:** `BucketOrigin` moves from `Studiometa\Foehn\PageCache\ServerConfig` to `Studiometa\Foehn\Helpers`. Change its imports. `rector/upgrade.php` applies this change.
