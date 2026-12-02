<?php

declare(strict_types=1);

namespace Demo\Hooks;

use Demo\Jobs\MeasurePlaceholderColor;
use Studiometa\Foehn\Attributes\AsAction;
use Studiometa\Foehn\Contracts\ImageTransformer;

use function Studiometa\Foehn\dispatch;

/**
 * Queue the measure of the placeholder colour of each new photograph.
 *
 * `dispatch()` stores the job in Action Scheduler and returns, so an upload, or the
 * import of the seeders, does not wait for it. See Demo\Jobs\MeasurePlaceholderColorHandler.
 */
final readonly class PlaceholderColorHooks
{
    public function __construct(
        private ImageTransformer $transformer,
    ) {}

    /**
     * Only a type the transformer can read: a PDF or an SVG has no copy to measure.
     */
    #[AsAction('add_attachment')]
    public function measure(int $attachmentId): void
    {
        if (!$this->transformer->supports((string) get_post_mime_type($attachmentId))) {
            return;
        }

        dispatch(new MeasurePlaceholderColor($attachmentId));
    }
}
