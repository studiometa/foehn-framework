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
    case UpToDate = 'up to date';
    case Edited = 'edited by a person';
}
