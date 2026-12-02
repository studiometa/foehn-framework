<?php

declare(strict_types=1);

namespace Demo\Migrations;

use Demo\Jobs\MeasurePlaceholderColor;
use Demo\Models\Photograph;
use Studiometa\Foehn\Contracts\ImageTransformer;
use Studiometa\Foehn\Contracts\MigratesUp;

use function Studiometa\Foehn\dispatch;

/**
 * Queue the measure of the placeholder colour of each photograph uploaded before
 * Demo\Hooks\PlaceholderColorHooks existed.
 *
 * The hook only sees the attachments added after it. This migration queues one job
 * for each image that the transformer can read and that has no colour yet, so the
 * demo that runs in production gets its colours on the next cron passes.
 *
 * Idempotent: a second run finds every colour measured, and queues nothing.
 */
final class MeasurePlaceholderColors implements MigratesUp
{
    public string $name = '2026-12-02_measure_placeholder_colors';

    public function __construct(
        private readonly ImageTransformer $transformer,
    ) {}

    public function up(): void
    {
        $ids = get_posts([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'post_mime_type' => 'image',
            'fields' => 'ids',
            'posts_per_page' => -1,
        ]);

        foreach ($ids as $id) {
            $id = (int) $id;

            if (get_post_meta($id, Photograph::PLACEHOLDER_COLOR, true) !== '') {
                continue;
            }

            if ($this->transformer->supports((string) get_post_mime_type($id))) {
                dispatch(new MeasurePlaceholderColor($id));
            }
        }
    }
}
