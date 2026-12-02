<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Images;

use Studiometa\Foehn\Contracts\ImageTransformer;

/**
 * The candidates of a `srcset`, each one advertised at the width of its file.
 *
 * Used by `ContentImageHooks` and by `image_sources()`, so both write the same
 * descriptors for the same image.
 *
 * Each width is first rounded up to the grid of `GlideConfig` with
 * `GlideConfig::normalise()`, the rule the route applies: `801` gives a
 * `w=900` file, advertised as `900w`. Without a crop, the transform is
 * `fit=max`, which never enlarges the original: a width larger than the
 * original gives a file of the original width, advertised once at that width.
 * With a crop, `fit=crop` enlarges the original if necessary, so the descriptor
 * is the width on the grid.
 */
final class Srcset
{
    /**
     * The URL of each candidate, by the width of its file, ascending.
     *
     * A URL that the transformer hands back unchanged is not a candidate: it is
     * not that width. Another transformer than Glide has no grid that Føhn
     * knows, so its widths stay as they are.
     *
     * @param list<int> $widths
     * @param int|null  $natural The width of the original, or null when it is not known.
     * @param float     $crop    Height / width of a crop, or 0 for no crop.
     * @return array<int, string>
     */
    public static function candidates(
        ImageTransformer $transformer,
        string $src,
        array $widths,
        ?int $natural = null,
        float $crop = 0.0,
        ?string $fm = null,
    ): array {
        $candidates = [];

        foreach (self::grid($transformer, $widths) as $width) {
            // fit=max does not enlarge the original, so the file is never wider
            // than the original.
            $real = $crop <= 0 && $natural !== null && $natural > 0 ? min($width, $natural) : $width;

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
                    'fm' => $fm,
                ],
                static fn(mixed $value): bool => $value !== null,
            );

            $url = $transformer->url($src, $transform);

            if ($url !== $src) {
                $candidates[$real] = $url;
            }
        }

        ksort($candidates);

        return $candidates;
    }

    /**
     * The `srcset` attribute of the candidates.
     *
     * @param array<int, string> $candidates
     */
    public static function attribute(array $candidates): string
    {
        $srcset = [];

        foreach ($candidates as $width => $url) {
            $srcset[] = $url . ' ' . $width . 'w';
        }

        return implode(', ', $srcset);
    }

    /**
     * The widths on the grid of the transformer, ascending and without duplicates.
     *
     * @param list<int> $widths
     * @return list<int>
     */
    private static function grid(ImageTransformer $transformer, array $widths): array
    {
        $grid = [];

        foreach ($widths as $width) {
            $snapped = $transformer instanceof GlideTransformer
                ? $transformer->config()->normalise(['w' => $width])['w'] ?? null
                : $width;

            if ($snapped !== null) {
                $grid[] = (int) $snapped;
            }
        }

        $grid = array_values(array_unique($grid));
        sort($grid);

        return $grid;
    }
}
