<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use Studiometa\Foehn\Translations\TranslationMode;

/**
 * The translation mode of one meta key of one object.
 */
final readonly class FieldMode
{
    /**
     * @param string $key The meta key, as the object stores it.
     * @param true|array<array-key, mixed> $paths The paths of the texts in the value: true is all of them.
     * @param bool $container Whether the key holds the structure of a repeater or of a flexible content. Its value
     *        is a number or a list of layout names, never a text.
     * @param bool $row Whether the key is the one of a field in a row of a repeater or of a flexible content.
     */
    public function __construct(
        public string $key,
        public TranslationMode $mode,
        public true|array $paths = true,
        public bool $container = false,
        public bool $row = false,
    ) {}
}
