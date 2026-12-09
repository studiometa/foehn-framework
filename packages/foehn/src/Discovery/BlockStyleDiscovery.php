<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Discovery;

use Studiometa\Foehn\Attributes\AsBlockStyle;
use Studiometa\Foehn\Attributes\AsDiscovery;
use Studiometa\Foehn\Discovery\Concerns\IsWpDiscovery;
use Tempest\Discovery\Discovery;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Reflection\ClassReflector;

/**
 * Discovers #[AsBlockStyle] attributes and registers the styles with
 * `register_block_style()`.
 *
 * WordPress keeps the styles in a registry on the server. It gives them to the
 * editor, for core blocks as for theme blocks, and prints the inline style of a
 * block when the block renders. The styles must be registered on `init`, so this
 * is a Main phase discovery.
 */
#[AsDiscovery(phase: DiscoveryPhase::Main)]
final class BlockStyleDiscovery implements Discovery
{
    use IsWpDiscovery;

    /**
     * Discover block style attributes on a class.
     */
    public function discover(DiscoveryLocation $location, ClassReflector $class): void
    {
        if (!$this->isConcrete($class)) {
            return;
        }

        foreach ($class->getReflection()->getAttributes(AsBlockStyle::class) as $reflected) {
            $this->addItem($location, [
                'attribute' => $reflected->newInstance(),
                'className' => $class->getName(),
            ]);
        }
    }

    /**
     * Apply discovered block styles by registering them.
     */
    public function apply(): void
    {
        foreach ($this->getItems() as $item) {
            /** @var array{attribute: AsBlockStyle, className: class-string} $item */
            $attribute = $item['attribute'];

            foreach ($attribute->blocks() as $block) {
                register_block_style($block, self::properties($attribute));
            }
        }
    }

    /**
     * The style properties that `register_block_style()` reads.
     *
     * @return array<string, mixed>
     */
    private static function properties(AsBlockStyle $attribute): array
    {
        $properties = [
            'name' => $attribute->name,
            'label' => $attribute->label,
        ];

        if ($attribute->isDefault) {
            $properties['is_default'] = true;
        }

        if ($attribute->inlineStyle !== null) {
            $properties['inline_style'] = $attribute->inlineStyle;
        }

        if ($attribute->styleHandle !== null) {
            $properties['style_handle'] = $attribute->styleHandle;
        }

        if ($attribute->styleData !== []) {
            $properties['style_data'] = $attribute->styleData;
        }

        return $properties;
    }
}
