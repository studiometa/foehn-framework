<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Run;

use Studiometa\Foehn\Translate\Content\Outcome;

/**
 * What a content run did.
 */
final class ContentReport
{
    public int $created = 0;

    public int $updated = 0;

    public int $upToDate = 0;

    /**
     * The translations that a person wrote or changed after Føhn wrote them.
     */
    public int $edited = 0;

    /**
     * The translations that Føhn never wrote: a person wrote them, or another tool did.
     */
    public int $unmanaged = 0;

    public int $failed = 0;

    /**
     * The items that had nothing to write: a menu with no item that can be translated.
     */
    public int $skipped = 0;

    /**
     * Whether the run stopped before the last post, because the budget ended or a text had no translation.
     */
    public bool $stopped = false;

    /**
     * Whether another run held the lock, so this one did nothing.
     */
    public bool $locked = false;

    /**
     * Count the outcome of one item.
     */
    public function count(Outcome $outcome): void
    {
        match ($outcome) {
            Outcome::Created => $this->created++,
            Outcome::Updated, Outcome::Completed => $this->updated++,
            Outcome::UpToDate => $this->upToDate++,
            Outcome::Edited => $this->edited++,
            Outcome::Failed => $this->failed++,
            Outcome::Unmanaged => $this->unmanaged++,
            Outcome::Skipped => $this->skipped++,
        };
    }

    /**
     * Add the counts of another report.
     */
    public function add(self $other): void
    {
        $this->created += $other->created;
        $this->updated += $other->updated;
        $this->upToDate += $other->upToDate;
        $this->edited += $other->edited;
        $this->unmanaged += $other->unmanaged;
        $this->failed += $other->failed;
        $this->skipped += $other->skipped;
        $this->stopped = $this->stopped || $other->stopped;
        $this->locked = $this->locked || $other->locked;
    }

    /**
     * The sentence that a command prints at its end.
     */
    public function summary(): string
    {
        return sprintf(
            '%d created, %d updated, %d up to date, %d edited by a person, %d not managed by Føhn, %d failed%s.',
            $this->created,
            $this->updated,
            $this->upToDate,
            $this->edited,
            $this->unmanaged,
            $this->failed,
            $this->skipped > 0 ? sprintf(', %d skipped', $this->skipped) : '',
        );
    }

    public function written(): int
    {
        return $this->created + $this->updated;
    }
}
