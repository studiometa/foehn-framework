<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Rector\V0_15_0;

use PhpParser\Node;
use PhpParser\Node\Attribute;
use Rector\Rector\AbstractRector;

/**
 * The `template` argument of `#[AsBlock]` and `#[AsAcfBlock]` is removed. No code read it:
 * `render()` gives the markup of a block.
 *
 *     #[AsBlock(name: 'theme/hero', title: 'Hero', template: 'blocks/hero')]
 *         → #[AsBlock(name: 'theme/hero', title: 'Hero')]
 *
 * A positional argument at the old position of `template` is removed too.
 */
final class RemoveBlockTemplateArgumentRector extends AbstractRector
{
    /**
     * The attribute classes, and the position of `template` in their constructor.
     */
    private const array POSITIONS = [
        'Studiometa\Foehn\Attributes\AsBlock' => 11,
        'Studiometa\Foehn\Attributes\AsAcfBlock' => 8,
    ];

    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Attribute::class];
    }

    public function refactor(Node $node): ?Node
    {
        if (!$node instanceof Attribute) {
            return null;
        }

        $position = self::POSITIONS[$this->getName($node->name)] ?? null;

        if ($position === null) {
            return null;
        }

        $args = [];

        foreach ($node->args as $index => $arg) {
            $isTemplate = $arg->name === null ? $index === $position : $this->isName($arg->name, 'template');

            if (!$isTemplate) {
                $args[] = $arg;
            }
        }

        if (count($args) === count($node->args)) {
            return null;
        }

        $node->args = $args;

        return $node;
    }
}
