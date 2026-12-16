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

    /** A person wrote or changed the translation. Føhn never overwrites it. */
    case Edited = 'edited';
}
