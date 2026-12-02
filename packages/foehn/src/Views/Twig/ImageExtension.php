<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Views\Twig;

use Studiometa\Foehn\Attributes\AsTwigExtension;
use Studiometa\Foehn\Contracts\ImageTransformer;
use Studiometa\Foehn\Data\ImageData;
use Studiometa\Foehn\Images\GlideTransformer;
use Timber\Image;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Asks the configured transformer for a size, from a template.
 *
 * ```twig
 * <img src="{{ image_url(post.thumbnail, { w: 400, h: 267, fit: 'crop' }) }}" />
 * <img src="{{ image_url(post.thumbnail, { w: 800, fm: 'webp' }) }}" />
 * ```
 *
 * A template says what size it wants, never who produces it. With no transformer
 * configured the source URL comes back and the page still renders — which is what
 * makes this safe to write everywhere. An image of a type the transformer cannot
 * read, such as an SVG or a GIF, also gets its source URL.
 *
 * `image_sources()` gives `src`, `srcset` and `sizes` for an eager image, and
 * `figure_glide_attr()` the attributes that mount `FigureGlide` of studiometa/ui
 * on a lazy one. See docs/guide/images.md.
 *
 * An image is a Timber image, an `ImageData` (or its array in a context), an ACF
 * image array, or a URL.
 */
#[AsTwigExtension]
final class ImageExtension extends AbstractExtension
{
    /** The widths of `image_sources()` when a template gives none. */
    public const array WIDTHS = [400, 800, 1200, 1600, 2000, 2400];

    public function __construct(
        private readonly ImageTransformer $transformer,
    ) {}

    /**
     * @return list<TwigFunction>
     */
    public function getFunctions(): array
    {
        return [
            new TwigFunction('image_url', $this->url(...)),
            new TwigFunction('image_sources', $this->sources(...)),
            new TwigFunction('figure_glide_attr', $this->figureGlideAttributes(...)),
        ];
    }

    /**
     * @param array<string, string|int> $transform
     */
    public function url(mixed $image, array $transform = []): string
    {
        $resolved = $this->resolve($image);

        if ($resolved === null) {
            return '';
        }

        if (!$this->transformer->supports($resolved['mime'])) {
            return $resolved['src'];
        }

        return $this->transformer->url($resolved['src'], $transform);
    }

    /**
     * `src`, `srcset` and `sizes` of an eager image, one candidate per width.
     *
     * Options:
     *
     * - `widths`: the candidate widths, `WIDTHS` by default;
     * - `sizes`: the `sizes` attribute, `100vw` by default;
     * - `fm`: the output format;
     * - `crop`: height / width of the crop, with `fit=crop`;
     * - `cover`: width / height of an `object-fit: cover` box. When the image is
     *   wider than the box, each length of `sizes` grows by the ratio of the two.
     *
     * Each width is first rounded up to the grid of the transformer, so its `w`
     * descriptor is the width of the file the transformer produces. Without `crop`,
     * the transform is `fit=max`, which never enlarges the original: a width larger
     * than the original gives a file of the original width, and is advertised as
     * that width, once. With `crop`, `fit=crop` produces the exact width, enlarged
     * if necessary. `src` is the largest candidate. For a type the transformer does
     * not support, `src` is the original URL and `srcset` and `sizes` are `false`.
     *
     * @param array{widths?: list<int>, sizes?: string, fm?: string, crop?: float|int, cover?: float|int} $options
     * @return array{src: string, srcset: string|false, sizes: string|false}
     */
    public function sources(mixed $image, array $options = []): array
    {
        $resolved = $this->resolve($image);
        $src = $resolved['src'] ?? '';
        $none = ['src' => $src, 'srcset' => false, 'sizes' => false];

        if ($resolved === null || !$this->transformer->supports($resolved['mime'])) {
            return $none;
        }

        $crop = (float) ($options['crop'] ?? 0);
        $natural = $resolved['width'];
        $candidates = [];

        foreach ($this->grid($options['widths'] ?? self::WIDTHS) as $width) {
            // The width of the file. fit=max does not enlarge the original, so an
            // original narrower than every width is advertised at its own width.
            $real = $crop <= 0 && $natural !== null ? min($width, $natural) : $width;

            // The widths are ascending: the first request for a file width is the
            // smallest one.
            if (array_key_exists($real, $candidates)) {
                continue;
            }

            $transform = array_filter(
                [
                    'w' => $width,
                    'h' => $crop > 0 ? (int) round($width * $crop) : null,
                    'fit' => $crop > 0 ? 'crop' : 'max',
                    'fm' => $options['fm'] ?? null,
                ],
                static fn(mixed $value): bool => $value !== null,
            );

            $url = $this->transformer->url($src, $transform);

            // A URL the transformer hands back unchanged is not that width.
            if ($url !== $src) {
                $candidates[$real] = $url;
            }
        }

        if ($candidates === []) {
            return $none;
        }

        ksort($candidates);
        $srcset = [];

        foreach ($candidates as $width => $url) {
            $srcset[] = $url . ' ' . $width . 'w';
        }

        return [
            'src' => end($candidates),
            'srcset' => implode(', ', $srcset),
            'sizes' => $this->coverSizes(
                $options['sizes'] ?? '100vw',
                (float) ($options['cover'] ?? 0),
                $this->ratio($resolved, $crop),
            ),
        ];
    }

    /**
     * The attributes that mount `FigureGlide` on the `Figure` of studiometa/ui.
     *
     * The grid of `GlideConfig` goes to the `step` and `maxSize` options, so each
     * URL the component builds is one the route accepts. An empty array when the
     * transformer is not Glide, or does not support the type of the image: the
     * `Figure` then loads the URL of the template.
     *
     * @param array{fit?: string, fm?: string} $options
     * @return array<string, string|int>
     */
    public function figureGlideAttributes(mixed $image, array $options = []): array
    {
        $resolved = $this->resolve($image);

        if (
            $resolved === null
            || !$this->transformer instanceof GlideTransformer
            || !$this->transformer->supports($resolved['mime'])
        ) {
            return [];
        }

        $config = $this->transformer->config();

        return array_filter(
            [
                'data_component' => 'FigureGlide',
                'data_option_step' => $config->step(),
                'data_option_max_size' => $config->maxSize(),
                'data_option_fit' => $options['fit'] ?? '',
                'data_option_fm' => $options['fm'] ?? '',
            ],
            static fn(string|int $value): bool => $value !== '',
        );
    }

    /**
     * The widths on the grid of the transformer, ascending and without duplicates.
     *
     * `GlideConfig::normalise()` rounds a width up to its `step` and refuses one
     * larger than `maxSize`, which is the rule the route applies. Another
     * transformer has no grid that Føhn knows, so its widths stay as they are.
     *
     * @param list<int> $widths
     * @return list<int>
     */
    private function grid(array $widths): array
    {
        $grid = [];

        foreach ($widths as $width) {
            $snapped = $this->transformer instanceof GlideTransformer
                ? $this->transformer->config()->normalise(['w' => $width])['w'] ?? null
                : $width;

            if ($snapped !== null) {
                $grid[] = (int) $snapped;
            }
        }

        $grid = array_unique($grid);
        sort($grid);

        return $grid;
    }

    /**
     * The URL, the media type and the width of an image, or null for no image.
     *
     * An unknown media type is an empty string, which no transformer supports: the
     * original URL is a slower page, never a broken image.
     *
     * @return array{src: string, mime: string, width: int|null, height: int|null}|null
     */
    private function resolve(mixed $image): ?array
    {
        // An ACF image array has `url` and `ID`; an ImageData array has `src` and `id`.
        [$src, $id, $mime, $width, $height] = match (true) {
            $image instanceof Image => [$image->src(), 0, $image->post_mime_type, $image->width(), $image->height()],
            $image instanceof ImageData => [$image->src, $image->id, '', $image->width, $image->height],
            is_array($image) => [
                (string) ($image['url'] ?? $image['src'] ?? ''),
                (int) ($image['ID'] ?? $image['id'] ?? 0),
                (string) ($image['mime_type'] ?? ''),
                is_numeric($image['width'] ?? null) ? (int) $image['width'] : null,
                is_numeric($image['height'] ?? null) ? (int) $image['height'] : null,
            ],
            default => [is_string($image) ? $image : '', 0, '', null, null],
        };

        if ($src === '') {
            return null;
        }

        if (!$mime && $id > 0) {
            $mime = get_post_mime_type($id);
        }

        if (!$mime) {
            // A plain URL has no attachment, so its extension is the only information.
            $mime = wp_check_filetype((string) parse_url($src, PHP_URL_PATH))['type'];
        }

        return [
            'src' => $src,
            'mime' => is_string($mime) ? $mime : '',
            'width' => $width ?: null,
            'height' => $height ?: null,
        ];
    }

    /**
     * Width / height of the image as it is served, or 0 when it is not known.
     *
     * @param array{width: int|null, height: int|null} $image
     */
    private function ratio(array $image, float $crop): float
    {
        if ($crop > 0) {
            return 1 / $crop;
        }

        return $image['width'] !== null && $image['height'] !== null ? $image['width'] / $image['height'] : 0.0;
    }

    /**
     * `sizes` for an image in an `object-fit: cover` box.
     *
     * An image wider than its box fills the height of the box, so it is shown wider
     * than the box by the ratio of the two formats. Each length of `sizes` grows by
     * that ratio. An image narrower than the box fills its width: `sizes` is right.
     */
    private function coverSizes(string $sizes, float $cover, float $ratio): string
    {
        if ($cover <= 0 || $ratio <= $cover) {
            return $sizes;
        }

        $factor = round($ratio / $cover, 3);
        $entries = [];

        foreach (explode(',', $sizes) as $entry) {
            $entry = trim($entry);
            $space = strrpos($entry, ' ');
            $condition = $space === false ? '' : substr($entry, 0, $space + 1);
            $length = $space === false ? $entry : substr($entry, $space + 1);
            $entries[] = sprintf('%scalc(%s * %s)', $condition, $length, $factor);
        }

        return implode(', ', $entries);
    }
}
