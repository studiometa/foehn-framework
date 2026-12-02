<?php

declare(strict_types=1);

namespace Demo\Jobs;

use Demo\Models\Photograph;
use GdImage;
use Studiometa\Foehn\Attributes\AsJob;
use Studiometa\Foehn\Contracts\ImageTransformer;

/**
 * Store the average colour of a photograph, so its lazy Figure shows that colour
 * before the file loads, and not a grey box.
 *
 * The work reads pixels, so it does not run in the request that uploads the file:
 * Demo\Hooks\PlaceholderColorHooks dispatches it when an attachment is added, and
 * Action Scheduler runs it on the next cron pass. It asks the transformer for a small
 * copy (100 px wide) and not the original, which can be several megabytes in the
 * bucket. A copy that does not load, or is not an image, stores nothing: the
 * template then keeps the default placeholder colour.
 */
#[AsJob(group: 'demo')]
final readonly class MeasurePlaceholderColorHandler
{
    public function __construct(
        private ImageTransformer $transformer,
    ) {}

    public function __invoke(MeasurePlaceholderColor $job): void
    {
        $src = wp_get_attachment_url($job->attachmentId);

        if (!is_string($src) || $src === '') {
            return;
        }

        $response = wp_remote_get($this->transformer->url($src, ['w' => 100, 'fit' => 'max']), ['timeout' => 30]);
        $type = wp_remote_retrieve_header($response, 'content-type');

        // An error page is not a copy: GD would warn on it.
        if (
            (int) wp_remote_retrieve_response_code($response) !== 200
            || !is_string($type)
            || !str_starts_with($type, 'image/')
        ) {
            return;
        }

        $image = imagecreatefromstring(wp_remote_retrieve_body($response));

        if (!$image instanceof GdImage) {
            return;
        }

        update_post_meta($job->attachmentId, Photograph::PLACEHOLDER_COLOR, self::averageColor($image));
    }

    /**
     * The average colour of an image, as `#rrggbb`: GD resamples it to one pixel.
     */
    public static function averageColor(GdImage $image): string
    {
        $pixel = imagecreatetruecolor(1, 1);
        imagecopyresampled($pixel, $image, 0, 0, 0, 0, 1, 1, imagesx($image), imagesy($image));
        $rgb = imagecolorat($pixel, 0, 0);

        return sprintf('#%02x%02x%02x', ($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
    }
}
