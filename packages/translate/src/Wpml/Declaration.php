<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Wpml;

use Studiometa\Foehn\Translations\TranslationMode;

/**
 * A meta key and the way it is translated, as the project declares it.
 */
final readonly class Declaration
{
    /**
     * @param string $key The meta key. A field in a row of a repeater or of a flexible content has a `*` for the row number.
     * @param 'post'|'term' $objectType The kind of object that has the meta.
     * @param TranslationMode|null $mode Null when the project declares nothing.
     * @param string $type The type of the field: an ACF type (`text`, `link`), or the control or the type of a post meta.
     * @param string $source Where the declaration is, for a message to a person.
     * @param list<string> $texts The sub keys of the value that are text. Empty when the value is all text.
     * @param string $subtype The post type or the taxonomy of a post meta. Empty is each one.
     * @param bool $container Whether the key holds the structure of a repeater or of a flexible content.
     */
    public function __construct(
        public string $key,
        public string $objectType,
        public ?TranslationMode $mode,
        public string $type,
        public string $source,
        public array $texts = [],
        public string $subtype = '',
        public bool $container = false,
    ) {}

    /**
     * Whether the key is the one of a field in a row, which `wpml-config.xml` cannot list.
     */
    public function inRow(): bool
    {
        return str_contains($this->key, '*');
    }
}
