<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

/**
 * What a run did with the translation of one post.
 */
enum Outcome: string
{
    case Created = 'created';
    case Updated = 'updated';
    /** The translation was fine, and it got the terms that it lacked. */
    case Completed = 'completed';
    case UpToDate = 'up to date';
    /** There was nothing to write: a menu with no item that can be translated. */
    case Skipped = 'skipped';
    /** Føhn wrote the translation, and a person changed it since. */
    case Edited = 'edited by a person';
    /** The translation could not be written, and nothing was recorded. */
    case Failed = 'failed';
    /** Føhn never wrote the translation. */
    case Unmanaged = 'not managed by Føhn';

    /**
     * The outcome for a translation that a person owns.
     */
    public static function leftAlone(Status $status): self
    {
        return $status === Status::Unmanaged ? self::Unmanaged : self::Edited;
    }

    /**
     * Whether the run wrote a translation.
     */
    public function isWritten(): bool
    {
        return $this === self::Created || $this === self::Updated || $this === self::Completed;
    }
}
