<?php

declare(strict_types=1);

namespace Demo\Jobs;

use Demo\Models\Photograph;
use GdImage;
use Studiometa\Foehn\Attributes\AsJob;
use Studiometa\Foehn\Contracts\ImageTransformer;

use function Studiometa\Foehn\report;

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
 *
 * Such a copy is a fault of the transformer or of the network, not of the photograph.
 * The handler gives it to `report()`, which sends it to Demo\Reporters\LogReporter,
 * and goes on: the job does not fail for a colour that only decorates the page. Any
 * other exception fails the job: Føhn gives it to LogReporter with `source: job`, and
 * Action Scheduler marks the action failed.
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

        try {
            $body = $this->copy($this->transformer->url($src, ['w' => 100, 'fit' => 'max']));
        } catch (CopyNotLoaded $e) {
            report($e, ['attachment' => $job->attachmentId]);

            return;
        }

        $image = imagecreatefromstring($body);

        if (!$image instanceof GdImage) {
            return;
        }

        update_post_meta($job->attachmentId, Photograph::PLACEHOLDER_COLOR, self::averageColor($image));
    }

    /**
     * The body of the small copy.
     *
     * @throws CopyNotLoaded When the request fails, or does not answer an image
     */
    private function copy(string $url): string
    {
        $response = wp_remote_get($url, ['timeout' => 30]);

        if (is_wp_error($response)) {
            throw new CopyNotLoaded($url, 0, $response->get_error_message());
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $type = wp_remote_retrieve_header($response, 'content-type');

        // An error page is not a copy: GD would warn on it.
        if ($status !== 200 || !is_string($type) || !str_starts_with($type, 'image/')) {
            throw new CopyNotLoaded(
                $url,
                $status,
                sprintf('HTTP %d, %s', $status, is_string($type) ? $type : 'no type'),
            );
        }

        return wp_remote_retrieve_body($response);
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
