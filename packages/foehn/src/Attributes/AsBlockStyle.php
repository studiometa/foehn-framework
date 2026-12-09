<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Attributes;

use Attribute;

/**
 * Register a block style: an alternative look of a block, which an author picks in
 * the "Styles" panel of the block. WordPress adds the class `is-style-<name>` to a
 * block with the style.
 *
 * Can be used on any class, and works for core blocks and for theme blocks.
 *
 * Usage:
 * ```php
 * #[AsBlockStyle(block: 'core/image', name: 'polaroid', label: 'Polaroid')]
 * #[AsBlockStyle(block: ['core/quote', 'core/pullquote'], name: 'serif', label: 'Serif')]
 * final class BlockStyles {}
 * ```
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class AsBlockStyle
{
    /**
     * @param string|list<string> $block Block name, or block names, that get the style (e.g. 'core/image')
     * @param string $name Style name. WordPress adds the class `is-style-<name>` to the block
     * @param string $label Shown in the "Styles" panel of the block
     * @param bool $isDefault Whether the style is the default style of the block
     * @param string|null $inlineStyle CSS that WordPress prints on the pages and in the editor
     * @param string|null $styleHandle Handle of a registered stylesheet that WordPress loads with the style
     * @param array<string, mixed> $styleData Styles in the theme.json format, for the blocks with the style
     */
    public function __construct(
        public string|array $block,
        public string $name,
        public string $label,
        public bool $isDefault = false,
        public ?string $inlineStyle = null,
        public ?string $styleHandle = null,
        public array $styleData = [],
    ) {}

    /**
     * The block names that get the style.
     *
     * @return list<string>
     */
    public function blocks(): array
    {
        return is_string($this->block) ? [$this->block] : $this->block;
    }
}
