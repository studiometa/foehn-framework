<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

/**
 * The state of the translation of a post in one language.
 */
enum Status: string
{
    /** There is no translation. */
    case Untranslated = 'untranslated';

    /** Føhn translated the post as it is now. */
    case Translated = 'translated';

    /** Føhn translated the post, and the source changed since. */
    case Outdated = 'outdated';

    /** Føhn wrote the translation, and a person changed it since. Føhn never overwrites it. */
    case Edited = 'edited';

    /** Føhn never wrote the translation: a person or another tool did. Føhn never overwrites it. */
    case Unmanaged = 'unmanaged';

    /**
     * Whether a person owns the translation, so that Føhn leaves it alone.
     */
    public function isHuman(): bool
    {
        return $this === self::Edited || $this === self::Unmanaged;
    }

    /**
     * Whether the translation teaches the memory. Only a translation that Føhn wrote and a person changed does: Føhn
     * never learns from a translation that it did not write.
     */
    public function learnsFrom(): bool
    {
        return $this === self::Edited;
    }
}
