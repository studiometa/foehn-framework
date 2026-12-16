<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Options;

/**
 * A string that a theme, a plugin or Polylang registered for translation in the "Translations" screen of Polylang.
 */
final readonly class RegisteredString
{
    public function __construct(
        public string $name,
        public string $text,
        public string $context,
        public bool $multiline,
    ) {}
}
