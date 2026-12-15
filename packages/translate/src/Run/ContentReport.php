<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Run;

/**
 * What a content run did.
 */
final class ContentReport
{
    public int $created = 0;

    public int $updated = 0;

    public int $upToDate = 0;

    public int $edited = 0;

    public int $failed = 0;

    /**
     * Whether the run stopped before the last post, because the budget ended or a text had no translation.
     */
    public bool $stopped = false;

    /**
     * Whether another run held the lock, so this one did nothing.
     */
    public bool $locked = false;

    public function written(): int
    {
        return $this->created + $this->updated;
    }
}
