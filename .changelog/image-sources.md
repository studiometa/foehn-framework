### Added

- `image_sources(image, { widths, sizes, fm, crop, cover })` gives `src`, `srcset` and `sizes` for an eager image, one candidate for each width, through the image transformer. Each width is rounded up to the grid of `GlideConfig`, and its `w` descriptor is the width of the file: without `crop`, the transform is `fit=max` and a width larger than the original is advertised at the original width. `cover` makes `sizes` larger for an image in an `object-fit: cover` box. For a type that the transformer does not support, `srcset` and `sizes` are `false` and `src` is the original URL.
- `figure_glide_attr(image, { fit, fm })` gives the `attr` of `@ui/Figure/Figure.twig` that mounts `FigureGlide` of `@studiometa/ui` 2.0.0-rc.4, with the `step` and `maxSize` of `GlideConfig`. It gives an empty array for a type that `GlideTransformer` does not support, or with another transformer.
- `GlideTransformer::config()` gives its `GlideConfig`.

### Changed

- `image_url()` also accepts an `ImageData`, its array, and an ACF image array.
