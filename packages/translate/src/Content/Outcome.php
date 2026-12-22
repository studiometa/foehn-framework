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
    case Edited = 'edited by a person';
    /** The translation could not be written, and nothing was recorded. */
    case Failed = 'failed';

    /**
     * Whether the run wrote a translation.
     */
    public function isWritten(): bool
    {
        return $this === self::Created || $this === self::Updated || $this === self::Completed;
    }
}
