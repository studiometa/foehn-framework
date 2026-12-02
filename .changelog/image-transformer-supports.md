### Changed

- `ImageTransformer` has a new method, `supports(string $mimeType): bool`. A class that implements `ImageTransformer` must add it, and return `true` only for the media types it can transform.
- `image_url()` returns the original URL of an image of a type that the transformer does not support, such as an SVG or a GIF. For a plain URL, the file extension gives the type.
- `ContentImageHooks` keeps the tag that WordPress wrote for an attachment of a type that the transformer does not support. An SVG in content no longer gets a transformer URL that answers 404, and an animated GIF keeps its animation.

### Added

- `GlideTransformer` supports JPEG, PNG and WebP, and AVIF when the Glide driver can read and write it.
- `GlideTransformer::config()` gives its `GlideConfig`.

### Fixed

- `ContentImageHooks` no longer makes a small image larger, and its `srcset` gives the real width of each file. Each URL now has `fit=max`, so Glide does not enlarge the original: a 320 px original was served as a 400 px file and advertised as `320w`. A width larger than the original is advertised once, at the width of the original. Each width is rounded up to the grid of `GlideConfig` before its descriptor is written.
