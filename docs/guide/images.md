# Images

WordPress generates the sizes a theme registers, at upload time. `#[AsImageSize]` is the right tool when the sizes are known up front, and the wrong one when they are not: an art-directed crop at an arbitrary size, WebP or AVIF, or a size added after five hundred images were already uploaded.

An `ImageTransformer` covers that second case. A template asks for a size and never learns who produced it:

```twig
<img src="{{ image_url(post.thumbnail, { w: 400, h: 267, fit: 'crop' }) }}" alt="" />
<img src="{{ image_url(post.thumbnail, { w: 800, fm: 'webp' }) }}" alt="" />
```

Keys drivers agree on: `w`, `h`, `fit` (`crop`, `contain`, `max`, `fill`) and `fm` (`webp`, `avif`, `jpg`, `png`). Quality is not one of them — it is a decision about the site rather than about one image, and every value it could take multiplies the cache.

## Choosing a driver

Nothing happens until a project asks. The default is `NullTransformer`, which returns the URL it was given — so the call above is safe to write before any driver exists, and a project that transforms nothing pays nothing.

```php
<?php
// theme/app/image.config.php

use Studiometa\Foehn\Config\ImageConfig;
use Studiometa\Foehn\Images\GlideTransformer;

return new ImageConfig(transformer: GlideTransformer::class);
```

See [ImageConfig](/api/image-config).

## The Glide driver

`GlideTransformer` serves transforms from this site, through `league/glide`. It is a `suggest`, not a dependency:

```bash
composer require league/glide
composer require league/flysystem-aws-s3-v3   # only if uploads live in a bucket
```

It follows the uploads. On local disk both the originals and the cache are directories under the uploads root; with `humanmade/s3-uploads` both are prefixes of the same bucket, reading where the plugin writes and caching beside it. Caching into the bucket is deliberate — a container loses its disk on every release, which is why the uploads left it.

The S3 client is the plugin's own, not a second one built from constants. The bucket and the region are constants, but what makes a non-AWS bucket reachable is not: `humanmade/s3-uploads` takes its endpoint, its path-style addressing and its checksum settings from the `s3_uploads_s3_client_params` filter, which is where [`S3UploadsEndpoint`](/guide/uploads) supplies them. Reading only the constants gives you a client pointed at AWS while the uploads go to MinIO — every transform 404s with the originals plainly present in the media library.

In a bucket, each result has the ACL that `humanmade/s3-uploads` gives each upload: `public-read` by default, or the value of `S3_UPLOADS_OBJECT_ACL`. Thus nginx can read a result anonymously, as it reads the uploads. A bucket with Block Public Access refuses a `public-read` write. For such a bucket, set `S3_UPLOADS_OBJECT_ACL` to `private` (the uploads need it too), and the results are private. The originals and a cache on local disk do not change.

The route is at the root of the site, in every language. With WPML or Polylang, a page in a language that is not the default links to `/_image/…`, not to `/en/_image/…`: the path comes from the `home` option, without the language. With a domain or a subdomain for each language, the URL keeps the host of the page. The rewrite rule answers on each host of the site.

### Serve the cache from the webserver

This is the part worth doing. Booting WordPress costs more than the transform saves, so every cache hit should be answered without PHP.

That requires the cache path to be something the webserver can assemble from the request. Glide's own key is `xxh3(path + params)`, which nginx cannot compute — so Føhn spells the transform into the path instead:

```
/_image/2016/06/photo.jpg?w=600&h=400&fit=crop&fm=webp
  →  <cache>/2016/06/photo.jpg/600x400-crop-webp
```

Which makes the rule a rewrite over named arguments:

```nginx
# Cached transforms, straight from disk. PHP only ever sees a miss.
location ^~ /_image/ {
    limit_req zone=foehn_image burst=100 nodelay;
    rewrite ^/_image/(.+)$ /wp-content/uploads/cache/glide/$1/${arg_w}x${arg_h}-${arg_fit}-${arg_fm} break;
    try_files $uri @foehn;
}

location @foehn {
    rewrite ^ /index.php last;
}
```

Named arguments and not `$args`, so the same transform written in another order finds the same file instead of building a second copy of it. With a bucket, the key of the nginx cache is the object path for the same reason (see [below](#the-nginx-cache-in-front-of-the-bucket)). An absent parameter leaves its slot empty, so a width-only resize is `600x--` and the shape stays fixed. Each URL that `image_url()` builds gives one object key. A URL that is not on the grid (`?w=601`) gives a key that does not exist, so it goes to PHP each time.

With uploads in a bucket, point the same rewrite at the bucket. The cache is at `cache/glide/` in the bucket, beside `uploads/`. The rule has the shape of the [uploads proxy](./uploads#where-the-images-are-served-from), and falls back to PHP when the object is not there:

```nginx
# http context, once for the server: the cache of the media and of the transforms.
proxy_cache_path /var/cache/nginx/uploads levels=1:2 keys_zone=media:16m inactive=30d max_size=1g;
```

```nginx
# Cached transforms, from the nginx cache or from the bucket. PHP only sees a miss.
location ^~ /_image/ {
    limit_req zone=foehn_image burst=100 nodelay;

    # Before the rewrite: `rewrite … break` stops the `set` directives after it.
    set $image_upstream "https://your-bucket-endpoint";

    # Path-style: /<bucket>/<key>. With a bucket hostname, remove /your-bucket.
    rewrite ^/_image/(.+)$ /your-bucket/cache/glide/$1/${arg_w}x${arg_h}-${arg_fit}-${arg_fm} break;

    proxy_pass $image_upstream;
    proxy_set_header Host your-bucket-endpoint;
    proxy_set_header Authorization "";
    proxy_ssl_server_name on;
    resolver 1.1.1.1 valid=300s;

    # See "The nginx cache in front of the bucket" below.
    proxy_cache media;
    proxy_cache_key $proxy_host$uri;
    proxy_cache_valid 200 30d;
    proxy_ignore_headers Cache-Control Expires Set-Cookie;
    proxy_cache_revalidate on;
    proxy_cache_lock on;
    proxy_cache_use_stale error timeout updating http_500 http_502 http_503 http_504;

    # The headers of the storage provider (AWS, Tigris, OVH, RustFS).
    proxy_hide_header x-amz-id-2;
    proxy_hide_header x-amz-request-id;
    proxy_hide_header x-amz-version-id;
    proxy_hide_header x-amz-server-side-encryption;
    proxy_hide_header x-amz-storage-class;
    proxy_hide_header Set-Cookie;
    proxy_hide_header x-amz-acl;
    proxy_hide_header x-amz-content-sha256;
    proxy_hide_header x-tigris-read-source;
    proxy_hide_header x-tigris-regions;
    proxy_hide_header x-tigris-served-from;
    proxy_hide_header Server-Timing;
    proxy_hide_header x-amz-replication-status;
    proxy_hide_header x-amz-meta-mtime;
    proxy_hide_header x-amz-meta-server-side-encryption;
    proxy_hide_header x-request-id;
    proxy_hide_header x-rustfs-effective-ec-block-size;

    # The bucket answers a missing key with 403 or 404. Both are a miss.
    proxy_intercept_errors on;
    error_page 403 404 = @foehn;

    expires 30d;
}
```

The [runtime image](./docker-image#media-and-image-transforms) writes this rule at boot from the `S3_UPLOADS_*` variables. `packages/demo/.ddev/nginx/image-cache.conf` is an example against RustFS, and `packages/demo/config/forge/production/nginx.conf` an example on Laravel Forge.

The rule works only when the bucket lets anonymous clients read `cache/glide/`: with the `public-read` ACL of each result, or with a bucket policy that allows `s3:GetObject`. Many S3-compatible providers (RustFS, MinIO) ignore object ACLs and need the bucket policy, as for the uploads. If the bucket refuses a read, every request goes to PHP. The site works, but each image boots WordPress.

#### The nginx cache in front of the bucket

Without `proxy_cache`, each request for a transform goes to the bucket. On the demo, with Tigris, that is one bucket request and 13 to 37 ms for each image. With the cache, nginx reads the transform from its own disk after the first request. Four directives need a reason:

- **`proxy_cache_valid 200 30d`, and no other status.** Not `206`: with a cache, nginx gets the full object from the bucket and sends the ranges itself, so the bucket never sends a `206`. Not `403` or `404`: a transform that is not built yet must reach PHP. A cached `404` would also stay in the cache after PHP has built the transform, and the image would be missing until the entry expires.
- **`proxy_cache_key $proxy_host$uri`.** After `rewrite … break`, `$uri` is the object path, `cache/glide/<path>/<w>x<h>-<fit>-<fm>`, which spells the transform. So there is one entry for each transform. The default key has `$request_uri`: `?h=400&w=600` and `?w=600&h=400` are then two entries, and an extra argument (`&x=123`) makes a new entry for each value. Each of these goes past the cache to the bucket. The key has no `$scheme`, because Føhn computes it to [purge the entry](#purge-of-the-nginx-cache), and PHP cannot know the scheme of the client (`http` behind a TLS proxy, `https` on a server with its own certificate). Use this key in your own rules too, for `/_image/` and for the media.
- **`proxy_ignore_headers Cache-Control Expires Set-Cookie`.** The bucket sends its own `Cache-Control` (Tigris: `max-age=3600`), and nginx obeys it before `proxy_cache_valid`. Without this directive, each entry goes back to the bucket after one hour. nginx also does not cache a response with a `Set-Cookie`, and some providers or a CDN in front of the bucket send one (`proxy_hide_header Set-Cookie` keeps it from the browser). The directive changes only the nginx cache: the browser gets the `expires` of the location.
- **No `add_header` in the location.** nginx serves a hit without PHP, so no PHP hook sends a security header: the location gets its headers from the `server` level. Set `X-Content-Type-Options: nosniff` there, for every response (see [Security headers at the server level](./uploads#security-headers-at-the-server-level)). A `location` that has its own `add_header` loses every `add_header` of the `server` (and `http`) level: nginx does not merge them. So keep the location without `add_header`, and it inherits the server-level headers on every nginx version. See [The headers of a hit](./page-cache#the-headers-of-a-hit). Do not add a debug header such as `add_header X-Cache $upstream_cache_status`: it is not for the browser. To see the cache status, put `$upstream_cache_status` in a `log_format` (`http` context) and give the location an `access_log` with that format. The runtime image does this: each line of `/_image/` and of the media proxy ends with `cache=HIT`, `cache=MISS` or another status.

`proxy_hide_header` removes the headers of the storage provider (`x-amz-*`, `x-tigris-*`, `x-rustfs-*`, `Server-Timing`). They tell the browser about the bucket and nothing more. `proxy_hide_header` has no wildcard, so give each header by its name. The list above is the list of the runtime image (`image-cache.conf.template` and `uploads-proxy.conf.template`):

| Header                                                                                       | Sent by                                                                                |
| -------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------- |
| `x-amz-id-2`, `x-amz-request-id`, `x-amz-acl`, `x-amz-content-sha256`, `x-amz-storage-class` | AWS and most S3-compatible providers                                                   |
| `x-amz-version-id`, `x-amz-replication-status`, `x-amz-meta-mtime`                           | OVH Object Storage (a bucket with versions or a replica, an object that rclone copied) |
| `x-amz-server-side-encryption`, `x-amz-meta-server-side-encryption`                          | An encrypted object                                                                    |
| `x-tigris-read-source`, `x-tigris-regions`, `x-tigris-served-from`, `Server-Timing`          | Tigris                                                                                 |
| `x-request-id`, `x-rustfs-effective-ec-block-size`                                           | RustFS                                                                                 |
| `Set-Cookie`                                                                                 | Some providers, or a CDN in front of the bucket                                        |

A header that your provider does not send costs nothing in the list.

The transforms and the media can share one zone: the keys do not collide, because the object paths are different (`cache/glide/` and `uploads/`).

#### Purge of the nginx cache

nginx keeps a transform and a media 30 days. When `ImageCacheHooks` forgets the transforms of an image, or when an editor deletes a media, the objects go from the bucket, but nginx continues to serve its copy until the entry expires. nginx OSS has no purge command. A missing cache file is a miss, so Føhn deletes the cache file of each object. Give the directory of the zone in a config file:

```php
<?php
// app/proxy-cache.production.config.php

use Studiometa\Foehn\Config\ProxyCacheConfig;

return new ProxyCacheConfig(directory: '/var/cache/nginx/uploads');
```

The directory is the `proxy_cache_path` of the zone, the same path as in the rule above. See [ProxyCacheConfig](/api/proxy-cache-config).

Then:

- `GlideTransformer::forget()` lists the transforms of the image, deletes them in the bucket, and then deletes their cache files.
- When a media is deleted, Føhn collects the attached file, the file before it was scaled (`original_image`), each size, and the backups of an edit. It deletes their cache files at `shutdown`, after WordPress deleted the files in the bucket.

The order is important. A purge before the delete in the bucket lets a request get the old object from the bucket, and nginx then keeps it 30 more days.

There is nothing to add to `FoehnConfig::hooks` for the media. The purge of transforms needs `ImageCacheHooks`, as the delete in the bucket does. A crop or a rotate in the media library writes files with new names, so their URLs are new: nothing to purge for the media.

The nginx rules must agree with Føhn:

- **The key is `proxy_cache_key $proxy_host$uri;`.** Føhn computes it from the same `S3_UPLOADS_*` variables as the runtime image: `S3_UPLOADS_PROXY_HOST`, or the host of `S3_UPLOADS_ENDPOINT` with the bucket as a subdomain, or with `/<bucket>` at the start of the path when `S3_UPLOADS_PATH_STYLE` is `true`. `$proxy_host` has the port only when the port is not the default port of the scheme, and Føhn does the same. `$uri` must be the object path, so use `rewrite … break` and a `proxy_pass` without a URI, as in the rules above.
- **The zone has `levels=1:2`.** nginx names a cache file after the MD5 of the key: `<zone>/<last character>/<two characters before it>/<md5>`. Another `levels` gives other paths, and the purge finds nothing.
- **PHP can delete the cache files.** nginx writes a file `0600` in a directory `0700`, so the nginx workers and PHP-FPM must run as the same user. The [runtime image](./docker-image#media-and-image-transforms) runs both as `application`. On another server, check the `user` line of `nginx.conf` and the `user` of the PHP-FPM pool of the site. A Forge site with user isolation runs PHP as its own user, so it cannot delete the files of a zone that the nginx workers write.

A purge that fails is silent: no warning and no exception. The image is then stale until the entry expires, and the page still works.

#### Results written private by an earlier version

Before this change, each result in a bucket was written `private`. A new ACL applies only to new results. `wp foehn cache:clear` clears the page cache, not the images. To make the old results readable, do one of these:

- Delete the cache prefix. The next request for each transform builds it again, with the new ACL. Each image then costs one transform again.

  ```bash
  aws s3 rm s3://your-bucket/cache/glide/ --recursive
  ```

- Set the ACL of the old results:

  ```bash
  aws s3api list-objects-v2 --bucket your-bucket --prefix cache/glide/ \
    --query 'Contents[].Key' --output text | tr '\t' '\n' |
    xargs -I{} aws s3api put-object-acl --bucket your-bucket --key {} --acl public-read
  ```

- Add a bucket policy that allows anonymous `s3:GetObject` on `your-bucket/cache/glide/*`. It applies to old and new results, whatever their ACL.

Add `--endpoint-url https://your-bucket-endpoint` to each `aws` command for a provider that is not AWS.

`^~` and not a regex location: a regex would lose to the `\.(jpg|png|webp)$` static-file rule most WordPress configurations already carry, and every transform would 404.

Keep the query string in the rewrite, and use a **named** location for the fallback. A URI internal redirect drops `$args`, and PHP is then handed one of its own URLs with no parameters on it.

Without the rule the site still works. It just pays a WordPress boot per image.

### There is no signature. There is a bound

A cold transform costs real CPU, so `?w=9999` must not be an instruction the site will follow. There are two ways to stop that: sign the URL so only transforms the site asked for can exist, or bound what may be asked for at all. Føhn does the second, and that is what lets a browser build these URLs — a signature needs a secret, so a client could only ever replay sizes the server chose in advance, which is the thing a responsive image is trying not to do.

`GlideConfig::normalise()` is the bound, and the same code runs on both ends: `image_url()` uses it to produce a URL that is valid by construction, and the route uses it to refuse one that is not.

| Parameter     | Rule                                                                 |
| ------------- | -------------------------------------------------------------------- |
| `w`, `h`      | a multiple of `step` (default 100), at most `maxSize` (default 2600) |
| `fit`         | `crop`, `contain`, `max`, `fill`                                     |
| `fm`          | `webp`, `avif`, `jpg`, `png`                                         |
| anything else | dropped                                                              |

Sizes are rounded **up** onto the grid rather than refused, so a template may write `w: 601` and get a URL that works — and `?w=601` and `?w=700` name the same cached file rather than two.

The allowlist is on the parameter **keys**, not only their values, and that is not fussiness. `Server::getAllParams()` finishes with `array_merge($all, $params)`, so any key that reaches Glide overrides what the server configured. An unknown parameter is not ignored; it wins.

### Rate limiting, and where it can actually go

The bound makes the number of transforms an image can have finite. It does not bound how fast someone walks that space — measured on the demo, a cold transform is ~55ms and eight FPM workers manage about 18 per second.

The obvious answer is to throttle only cache misses, since a hit costs nginx a couple of milliseconds. **That is not expressible in nginx.** `limit_req` runs in the preaccess phase, and a request arriving at the miss handler by internal redirect — `@named` or URI, it makes no difference — never has that phase applied again. Measured on the demo, the same limit allowed 15 of 15 on the miss location and 3 of 15 on the outer one.

So the limit covers hits as well, and a large burst is what makes that harmless:

```nginx
# http context — sites-enabled, not a server-level include
limit_req_zone $binary_remote_addr zone=foehn_image:10m rate=5r/s;
```

Real traffic is bursty and short — a gallery asks for thirty images at once and then stops. A walk is sustained. On the demo, `burst=100` lets a full page through untouched while a 260-request walk is cut to 136 served and 124 refused.

It is a throttle, not a shield: it is per-IP, so a distributed effort routes around it.

### What is left exposed

Without a signature, `/_image/<any path under uploads>` is an unauthenticated read path. On a default WordPress that is no new exposure — `/wp-content/uploads/` is already public. It matters for a site that puts access rules on its uploads directory, where `/_image/` bypasses them and serves a resized copy. `maxSize` caps what comes back, so the original bytes are never reachable, but the content is.

If that describes your site, do not enable the transformer.

### GD or Imagick

GD by default, and not for lack of ambition. Measured on a 2777x1973 photograph:

| Transform           | GD    | Imagick |
| ------------------- | ----- | ------- |
| cover 400x267 jpg   | 195ms | 425ms   |
| cover 400x267 webp  | 197ms | 430ms   |
| cover 1300x600 webp | 335ms | 528ms   |
| cover 200x200 avif  | 253ms | 440ms   |

GD is about twice as fast _and_ produces smaller files here, and it is the extension that is always present. Pass `imagick` to `GlideConfig` if a format or a colour profile needs it.

### Configuring Glide

Return a `GlideConfig` from a config file in the app directory. Føhn registers every object that an `app/*.config.php` file returns:

```php
<?php
// app/glide.config.php

use Studiometa\Foehn\Images\GlideConfig;

return new GlideConfig(
    driver: 'imagick',
    quality: 82,
    step: 100,
    maxSize: 2600,
);
```

| Option    | Default | Description                                                          |
| --------- | ------- | -------------------------------------------------------------------- |
| `driver`  | `'gd'`  | `gd` or `imagick`                                                    |
| `quality` | `82`    | Quality of lossy formats. A URL cannot change it                     |
| `step`    | `100`   | Widths and heights round up to a multiple of this value              |
| `maxSize` | `2600`  | The largest width or height. A multiple of `step`. Larger is refused |

See [GlideConfig](/api/glide-config) for the full reference.

### Invalidation

A cache key is built from the path and the transform, never from the content. Crop an image in the media library and every transform derived from it would keep serving the old pixels, indefinitely, because nothing else would invalidate them.

`ImageCacheHooks` forgets an image's transforms on `wp_update_attachment_metadata` and `delete_attachment`. Enable it in `foehn.config.php`, alongside the driver of `image.config.php`:

```php
<?php
// app/foehn.config.php

use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Images\ImageCacheHooks;

return new FoehnConfig(
    hooks: [ImageCacheHooks::class],
);
```

The hook deletes the transforms in the bucket. The nginx cache keeps a transform 30 days: with a [`ProxyCacheConfig`](#purge-of-the-nginx-cache), Føhn also deletes the cache files of the transforms, after the delete in the bucket. An image edited in WordPress has new URLs anyway: the edit saves a new file with a new name (`photo-e1733567890.jpg`). A plugin that replaces a file under the same name is different: the browsers keep the old pixels until their copy expires (`expires 30d`).

### Images in post content

`ContentImageHooks` sizes the images in post content with the transformer. WordPress builds the `srcset` of an image in the editor from the sizes it cut at upload time. When those files are missing, or the sizes are old, the `srcset` points to files that do not exist.

The hook rewrites `src`, `srcset` and, when WordPress did not set one, `sizes` of each `<img>` that is a media library attachment. Each candidate comes from the original, through the transformer, at the widths 400, 800, 1200, 1600, 2000 and 2400, with `fit=max`. Glide does not make a file larger than the original with `fit=max`, so the `w` descriptor of each candidate is the width of its file: for a 900 px original, `w=1200` gives a 900 px file, advertised as `900w`, and the larger widths are not offered again. An original smaller than 400 px has one candidate, at its own width. With `GlideTransformer`, each width is rounded up to the grid of `GlideConfig` first. An image that is not in the media library stays as it is.

Enable it with the driver, next to `ImageCacheHooks`:

```php
<?php
// app/foehn.config.php

use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Images\ContentImageHooks;
use Studiometa\Foehn\Images\ImageCacheHooks;

return new FoehnConfig(
    hooks: [ImageCacheHooks::class, ContentImageHooks::class],
);
```

With `NullTransformer`, the hook does nothing: every candidate would be the original URL, so it does not change the tag.

The hook also keeps the tag that WordPress wrote for an attachment of a type the transformer does not support, such as an SVG or a GIF. See [Formats](#formats).

## Responsive images with Figure

There are two ways to give the browser the correct size of an image. Use them with the [`Figure`](https://ui.studiometa.dev/reference/items/Figure/) component of `studiometa/ui`.

| Image                                                     | Use               | Why                                                                                                                               |
| --------------------------------------------------------- | ----------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| Lazy, below the fold                                      | `FigureGlide`     | It measures the rendered image and asks the Glide route for that size. It is more exact than a `srcset`, and it follows a resize. |
| Eager, above the fold, the largest contentful paint (LCP) | `image_sources()` | The browser must select a file before JavaScript runs. Only `srcset` and `sizes` can tell it which file.                          |

### Lazy images: `FigureGlide`

`FigureGlide` is a component of `@studiometa/ui` (2.0.0-rc.4 or later). `@studiometa/ui/autoload` mounts it on `data-component="FigureGlide"`. It sets `w` and `h` of the URL of the image to the rendered size, multiplied by the device pixel ratio, on a grid of `step` pixels and not above `maxSize`.

`figure_glide_attr(image, { fit, fm })` gives the attributes for the `attr` of `Figure`: `data-component="FigureGlide"`, and `data-option-step` and `data-option-max-size` from `GlideConfig`. Thus each URL that the component builds is a URL that the route accepts. `fit` and `fm` become `data-option-fit` and `data-option-fm`.

```twig
{% include '@ui/Figure/Figure.twig' with {
  src: image_url(image, { w: 800 }),
  width: image.width,
  height: image.height,
  alt: image.alt,
  fit: 'cover',
  attr: { class: 'card__image' }|merge(figure_glide_attr(image, { fit: 'crop', fm: 'webp' })),
} only %}
```

For a type that the transformer does not support (an SVG or a GIF), or with another transformer than `GlideTransformer`, `figure_glide_attr()` gives an empty array. The `Figure` then loads the URL of `image_url()`, which is the original URL for such a type.

Use `fit: 'crop'` for an image in an `object-fit: cover` box (`fit: 'cover'` of `Figure`). Glide then cuts the file to the ratio of the box, so the file has no pixels that the box hides. Without it, Glide uses `contain`: the file fits inside the box, and `object-fit: cover` enlarges it.

### Eager images: `image_sources()`

`image_sources(image, options)` gives `src`, `srcset` and `sizes`, with one candidate for each width:

```twig
{% set sources = image_sources(image, {
  widths: [800, 1200, 1600, 2000, 2400],
  sizes: '(min-width: 64rem) 50vw, 100vw',
  fm: 'webp',
}) %}

{% include '@ui/Figure/Figure.twig' with {
  src: sources.src,
  srcset: sources.srcset,
  sizes: sources.sizes,
  width: image.width,
  height: image.height,
  alt: image.alt,
  lazy: false,
  img_attr: { fetchpriority: 'high' },
} only %}
```

| Option   | Default                              | Description                                                                                                                                      |
| -------- | ------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| `widths` | `[400, 800, 1200, 1600, 2000, 2400]` | The widths of the candidates                                                                                                                     |
| `sizes`  | `'100vw'`                            | The `sizes` attribute                                                                                                                            |
| `fm`     | none                                 | The output format, for example `webp`                                                                                                            |
| `crop`   | none                                 | Height / width. Each candidate is cut to this ratio, with `fit=crop`                                                                             |
| `cover`  | none                                 | Width / height of an `object-fit: cover` box. When the image is wider than the box, each length of `sizes` grows by the ratio of the two formats |

- `src` is the largest candidate.
- Each width is rounded up to the grid of `GlideConfig` first, so the `w` descriptor is the width of the file that the route produces. For example, `801` gives a `w=900` file, advertised as `900w`. Two widths with the same result give one candidate.
- Without `crop`, the transform is `fit=max`, which never makes the file larger than the original. A width larger than the original gives a file of the original width, advertised as that width, once. An original smaller than every width has one candidate, at its own width. A plain URL has no known width, so this limit does not apply to it.
- With `crop`, the transform is `fit=crop`, which makes the file exactly the width on the grid, larger than the original if necessary.
- With `crop`, the height rounds up to the grid of `GlideConfig`. Select widths where width × crop is a multiple of `step`, or show the image with `object-fit: cover`.
- For a type that the transformer does not support, `src` is the original URL, and `srcset` and `sizes` are `false`. `Figure` then writes no `srcset` and no `sizes` attribute.

An image is a Timber image, an `ImageData` (or its array in a block context), an ACF image array, or a URL. The media type comes from the attachment when there is one, else from the file extension. The width of the original comes from the image; a URL has no width, so no width is removed.

## Formats

A driver says which media types it can transform, with `supports(string $mimeType): bool`. For a type it does not support, Føhn keeps the original URL:

- `image_url()` returns the original URL. For a Timber image, the media type comes from the attachment. For a plain URL, it comes from the file extension, through `wp_check_filetype()`. A URL with no known extension keeps its original URL.
- `ContentImageHooks` keeps the tag that WordPress wrote.

| Driver             | Supported types                                                                                   |
| ------------------ | ------------------------------------------------------------------------------------------------- |
| `NullTransformer`  | none                                                                                              |
| `GlideTransformer` | `image/jpeg`, `image/png`, `image/webp`, and `image/avif` when the driver can read and write AVIF |

Glide cannot read an SVG, so a transform URL of an SVG answers 404. Glide keeps only the first frame of a GIF, so an animated GIF stops moving. For these two types, the original file is the correct file.

GD supports AVIF only when PHP has `imageavif()` and `imagecreatefromavif()`. Imagick supports AVIF only when ImageMagick lists the `AVIF` format.

## What a driver may not do

Return a broken URL. A driver must return `false` from `supports()` for a type it cannot read. A driver that cannot produce a transform — an unreadable original, an image hosted elsewhere, a missing extension — returns the source URL. A missing size is a slower page; a broken URL is a missing image.
