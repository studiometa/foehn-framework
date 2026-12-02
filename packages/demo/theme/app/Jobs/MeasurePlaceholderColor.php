<?php

declare(strict_types=1);

namespace Demo\Jobs;

/**
 * Measure the colour of one photograph, for the placeholder of its Figure.
 *
 * The payload of a job: Demo\Jobs\MeasurePlaceholderColorHandler does the work.
 * `dispatch()` stores it in Action Scheduler, so it holds the attachment ID and not
 * the attachment.
 */
final readonly class MeasurePlaceholderColor
{
    public function __construct(
        public int $attachmentId,
    ) {}
}
