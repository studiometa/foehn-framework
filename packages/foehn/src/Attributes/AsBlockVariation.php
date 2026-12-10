<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Attributes;

use Attribute;

/**
 * Register a block variation: a block with preset attributes or inner blocks, which
 * shows as its own item in the inserter.
 *
 * Can be used on any class, and works for core blocks and for theme blocks. Føhn
 * registers the variation on the server, with the `get_block_type_variations` filter,
 * so it needs no editor JavaScript.
 *
 * Usage:
 * ```php
 * #[AsBlockVariation(
 *     block: 'core/group',
 *     name: 'card',
 *     title: 'Card',
 *     attributes: ['className' => 'card', 'layout' => ['type' => 'constrained']],
 *     innerBlocks: [['core/heading', ['level' => 3]], ['core/paragraph']],
 *     isActive: ['className'],
 * )]
 * final class BlockVariations {}
 * ```
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class AsBlockVariation
{
    /**
     * @param string $block Name of the block that gets the variation (e.g. 'core/group')
     * @param string $name Variation name, unique for the block
     * @param string $title Shown in the inserter
     * @param string|null $description Shown in the inserter and in the block sidebar
     * @param string|null $icon Dashicon name
     * @param string|null $category Block category. Null: the category of the block
     * @param list<string> $keywords Search keywords
     * @param array<string, mixed> $attributes Attribute values that the variation sets
     * @param list<mixed> $innerBlocks Inner blocks, as `[name, attributes, innerBlocks]` lists
     * @param list<'inserter'|'block'|'transform'> $scope Where the variation shows. Empty: in the inserter
     *   and in the block variation picker
     * @param list<string> $isActive Attribute names whose values identify the variation on a block
     * @param bool $isDefault Whether the variation replaces the block in the inserter
     */
    public function __construct(
        public string $block,
        public string $name,
        public string $title,
        public ?string $description = null,
        public ?string $icon = null,
        public ?string $category = null,
        public array $keywords = [],
        public array $attributes = [],
        public array $innerBlocks = [],
        public array $scope = [],
        public array $isActive = [],
        public bool $isDefault = false,
    ) {}

    /**
     * The variation, as WordPress and the editor read it.
     *
     * @return array<string, mixed>
     */
    public function toVariation(): array
    {
        $variation = [
            'name' => $this->name,
            'title' => $this->title,
        ];

        $optional = [
            'description' => $this->description,
            'icon' => $this->icon,
            'category' => $this->category,
            'keywords' => $this->keywords,
            'attributes' => $this->attributes,
            'innerBlocks' => $this->innerBlocks,
            'scope' => $this->scope,
            'isActive' => $this->isActive,
        ];

        foreach ($optional as $key => $value) {
            if ($value === null || $value === []) {
                continue;
            }

            $variation[$key] = $value;
        }

        if ($this->isDefault) {
            $variation['isDefault'] = true;
        }

        return $variation;
    }
}
