import { AbstractFigureDynamic } from '@studiometa/ui';

/**
 * A Figure whose source is cut by the Glide route of Føhn at the size it is shown.
 *
 * The template renders the image with `image_url()`, at a default size, so the page
 * shows an image before any script runs. On mount and on resize, this component
 * measures the image, multiplies by the device pixel ratio, and sets `w` and `h` of
 * the same Glide URL to that size: the other parameters (`fit`, `fm`) stay as the
 * template wrote them. `FigureShopify` and `FigureTwicpics` of @studiometa/ui do the
 * same for their CDNs.
 *
 * The route accepts a URL with no signature, but only on a grid: `GlideConfig` rounds
 * each dimension up to a multiple of `step` and refuses one larger than `maxSize`.
 * The two options take the defaults of `GlideConfig` (100 and 2600), so each URL this
 * component builds is a file the route caches. A larger image is scaled down to
 * `maxSize` with its ratio, which `fit: crop` and `object-fit: cover` absorb.
 */
export class FigureGlide extends AbstractFigureDynamic {
  static config = {
    ...AbstractFigureDynamic.config,
    name: 'FigureGlide',
    options: {
      ...AbstractFigureDynamic.config.options,
      step: { type: Number, default: 100 },
      maxSize: { type: Number, default: 2600 },
    },
  };

  /**
   * The Glide URL at the rendered size of the image.
   *
   * @param {string} src
   * @returns {string}
   */
  formatSrc(src) {
    const { step, maxSize } = this.$options;
    const { img } = this.$refs;
    const url = new URL(src, window.location.href);
    const ratio = window.devicePixelRatio || 1;
    let width = img.offsetWidth * ratio;
    let height = img.offsetHeight * ratio;

    // Not laid out yet (a hidden parent): keep the size of the template.
    if (width === 0 || height === 0) {
      return src;
    }

    const scale = Math.min(1, maxSize / Math.max(width, height));
    width = Math.min(maxSize, Math.ceil((width * scale) / step) * step);
    height = Math.min(maxSize, Math.ceil((height * scale) / step) * step);

    url.searchParams.set('w', String(width));

    if (url.searchParams.has('h')) {
      url.searchParams.set('h', String(height));
    }

    return url.toString();
  }
}
