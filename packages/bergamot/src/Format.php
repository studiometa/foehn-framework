<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Bergamot;

/**
 * How the engine reads a text: plain text, or HTML (tags and block comments are kept).
 */
enum Format: string
{
    /** The kind byte of a record. */
    case Text = 'T';
    case Html = 'H';
}
