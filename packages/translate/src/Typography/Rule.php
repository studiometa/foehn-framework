<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Typography;

/**
 * The typography of one language, for a run of plain text.
 *
 * A rule never sees a tag or an attribute: {@see Typography} gives it the text between the tags. A rule
 * must give the same result when it runs twice on the same text.
 */
interface Rule
{
    public function apply(string $text): string;
}
