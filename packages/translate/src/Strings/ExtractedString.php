<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Strings;

/**
 * A string of a theme that WordPress translates: the first argument of `__()`, or the two of `_n()`.
 */
final readonly class ExtractedString
{
    /**
     * @param string $singular The source string. For `__()` the only one.
     * @param string|null $plural The plural form of `_n()`.
     * @param string|null $context The context of `_x()`.
     */
    public function __construct(
        public string $singular,
        public ?string $plural = null,
        public ?string $context = null,
    ) {}

    /**
     * The key WordPress looks the translation up by: `context EOT singular`, or the singular alone.
     */
    public function key(): string
    {
        return $this->context === null ? $this->singular : $this->context . "\4" . $this->singular;
    }
}
