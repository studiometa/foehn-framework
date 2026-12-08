<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Rector\V0_14_0;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Name\FullyQualified;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;

/**
 * `Kernel::getFoehnConfig()` is removed:
 *
 *     $kernel->getFoehnConfig()    → $kernel->get(FoehnConfig::class)
 *
 * `Kernel::get()` reads the config from the container.
 */
final class ReplaceGetFoehnConfigRector extends AbstractRector
{
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class];
    }

    public function refactor(Node $node): ?Node
    {
        if (
            !$node instanceof MethodCall
            || !$this->isName($node->name, 'getFoehnConfig')
            || $node->args !== []
            || !$this->isObjectType($node->var, new ObjectType('Studiometa\Foehn\Kernel'))
        ) {
            return null;
        }

        // A new node for each call. With one node shared by all calls, the import of names
        // left a file without the `use` statement of `FoehnConfig`.
        $class = new ClassConstFetch(new FullyQualified('Studiometa\Foehn\Config\FoehnConfig'), 'class');

        return new MethodCall($node->var, 'get', [new Arg($class)]);
    }
}
