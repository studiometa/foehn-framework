# ImageTransformer

Turns an image URL and a transform into the URL of the transformed image. A template asks for a size and does not know the driver. `ImageConfig::$transformer` names the driver, so a project can use one driver locally and another in production. See [Images](/guide/images).

## Signature

```php
<?php

namespace Studiometa\Foehn\Contracts;

interface ImageTransformer
{
    public function supports(string $mimeType): bool;

    /**
     * @param array<string, string|int> $transform
     */
    public function url(string $src, array $transform): string;

    public function forget(string $src): void;
}
```

## Methods

| Method       | Description                                                                                                                                                 |
| ------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `supports()` | Whether the driver can transform an image of this media type, such as `image/jpeg`. An empty string is a type that is not known, and is not supported       |
| `url()`      | The URL of the transformed image, or `$src` unchanged when the driver cannot make it. `$src` is the image URL as WordPress gives it                         |
| `forget()`   | Forget each transform of this image. Føhn calls it when an attachment is edited or deleted, because the cache keys come from the path, not from the content |

A caller asks `supports()` before it builds a URL: the driver cannot always know the type of an image from its URL, and an SVG or a GIF must keep its URL.

## The transform

The transform is a plain array, so it can go through a Twig call. A driver ignores the keys it cannot use:

| Key      | Value                                                      |
| -------- | ---------------------------------------------------------- |
| `w`, `h` | The width and the height, in pixels                        |
| `fit`    | `crop` (fill and cut), `contain` (fit inside) or `stretch` |
| `fm`     | The output format: `webp`, `avif`, `jpg` or `png`          |
| `q`      | The quality, from 0 to 100                                 |

## Implementations

| Class              | Description                                                                         |
| ------------------ | ----------------------------------------------------------------------------------- |
| `GlideTransformer` | Transforms on the site with Glide, at `/_image/`. See [GlideConfig](./glide-config) |
| `NullTransformer`  | Returns `$src` unchanged. The default, when `ImageConfig::$transformer` is `null`   |

The kernel binds the interface to the class of `ImageConfig::$transformer`, made by the container. A class that does not implement the interface gives `NullTransformer`. See [ImageConfig](./image-config).

## Related

- [Guide: Images](/guide/images)
- [ImageConfig](./image-config)
- [GlideConfig](./glide-config)
