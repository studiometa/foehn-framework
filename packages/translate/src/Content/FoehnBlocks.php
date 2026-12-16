<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use Studiometa\Foehn\Attributes\AsBlock;
use Studiometa\Foehn\Blocks\BlockAttributeSchema;
use Studiometa\Foehn\Discovery\BlockDiscovery;
use Studiometa\Foehn\Discovery\DiscoveryRunner;
use Studiometa\Foehn\Inspect\DiscoveredItems;

/**
 * The translatable attributes of the Føhn blocks of the project, by block name.
 *
 * WordPress keeps only the registration part of the schema of a block, without the `control` key that
 * says which attributes are text. So the schema is read from the classes that discovery found.
 */
final class FoehnBlocks
{
    /**
     * @var array<string, array<string, 'text'|'html'>>|null
     */
    private ?array $blocks = null;

    public function __construct(
        private readonly DiscoveryRunner $runner,
    ) {}

    /**
     * @return array<string, 'text'|'html'> The format of each translatable attribute. Empty for a block that is not a Føhn block.
     */
    public function translatable(string $blockName): array
    {
        return $this->blocks()[$blockName] ?? [];
    }

    /**
     * The translatable attributes of each Føhn block, by block name.
     *
     * @return array<string, array<string, 'text'|'html'>>
     */
    public function all(): array
    {
        return $this->blocks();
    }

    /**
     * @return array<string, array<string, 'text'|'html'>>
     */
    private function blocks(): array
    {
        if ($this->blocks !== null) {
            return $this->blocks;
        }

        $blocks = [];

        foreach (new DiscoveredItems($this->runner)->of(BlockDiscovery::class) as $item) {
            $attribute = $item['attribute'] ?? null;
            $class = $item['className'] ?? null;

            if (!$attribute instanceof AsBlock || !is_string($class) || !method_exists($class, 'attributes')) {
                continue;
            }

            /** @var array<string, array<string, mixed>> $schema */
            $schema = $class::attributes();
            $blocks[$attribute->name] = BlockAttributeSchema::translatableAttributes($schema);
        }

        return $this->blocks = $blocks;
    }
}
