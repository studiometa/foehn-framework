<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Rector\V0_14_0;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;

/**
 * Moves a read of a value that leaves `FoehnConfig` in 0.14.0 to its new config class.
 *
 * The rule changes a read only when the config comes from the container at the same
 * place, because it can then ask the container for the new class instead:
 *
 *     Kernel::get(FoehnConfig::class)->recordErrors    → Kernel::get(ErrorsConfig::class)->recordErrors
 *     $kernel->getFoehnConfig()->tracesRequests()      → $kernel->get(TraceConfig::class)->tracesRequests()
 *     get(FoehnConfig::class)->imageTransformer        → get(ImageConfig::class)->transformer
 *
 * A read on a `FoehnConfig` in a variable or a property does not change: the class must
 * inject the new config, and the rule cannot know that the variable holds no other value.
 *
 * Each subclass is one change: the values that move to one config class.
 */
abstract class MoveFoehnConfigMemberRector extends AbstractRector
{
    private const string FOEHN_CONFIG = 'Studiometa\Foehn\Config\FoehnConfig';

    private const string KERNEL = 'Studiometa\Foehn\Kernel';

    private const string CONTAINER_GET = 'Tempest\Container\get';

    /**
     * The config class that gets the values.
     */
    abstract protected function configClass(): string;

    /**
     * The properties that move, old name => new name.
     *
     * @return array<string, string>
     */
    abstract protected function properties(): array;

    /**
     * The methods that move, old name => new name.
     *
     * @return array<string, string>
     */
    abstract protected function methods(): array;

    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [PropertyFetch::class, MethodCall::class];
    }

    public function refactor(Node $node): ?Node
    {
        if (!$node instanceof PropertyFetch && !$node instanceof MethodCall) {
            return null;
        }

        $name = $this->getName($node->name);
        $members = $node instanceof PropertyFetch ? $this->properties() : $this->methods();

        if ($name === null || !array_key_exists($name, $members)) {
            return null;
        }

        $config = $this->getNewConfig($node->var);

        if ($config === null) {
            return null;
        }

        $node->var = $config;
        $node->name = new Identifier($members[$name]);

        return $node;
    }

    /**
     * The same container call for the new config class, or null when `$expr` is not a
     * container call for `FoehnConfig`.
     */
    private function getNewConfig(Expr $expr): ?Expr
    {
        $args = [new Arg(new ClassConstFetch(new FullyQualified($this->configClass()), 'class'))];

        if ($expr instanceof StaticCall) {
            return $this->isName($expr->class, self::KERNEL)
            && $this->isName($expr->name, 'get')
            && $this->hasFoehnConfigArg($expr)
                ? new StaticCall($expr->class, 'get', $args)
                : null;
        }

        if ($expr instanceof MethodCall) {
            if (!$this->isObjectType($expr->var, new ObjectType(self::KERNEL))) {
                return null;
            }

            $isGetFoehnConfig = $this->isName($expr->name, 'getFoehnConfig') && $expr->args === [];
            $isGet = $this->isName($expr->name, 'get') && $this->hasFoehnConfigArg($expr);

            return $isGetFoehnConfig || $isGet ? new MethodCall($expr->var, 'get', $args) : null;
        }

        if ($expr instanceof FuncCall) {
            return $this->isName($expr, self::CONTAINER_GET) && $this->hasFoehnConfigArg($expr)
                ? new FuncCall($expr->name, $args)
                : null;
        }

        return null;
    }

    /**
     * Whether the call has one argument, and it is `FoehnConfig::class`.
     */
    private function hasFoehnConfigArg(StaticCall|MethodCall|FuncCall $call): bool
    {
        if ($call->isFirstClassCallable() || count($call->args) !== 1) {
            return false;
        }

        $arg = $call->args[0];

        return (
            $arg instanceof Arg
            && $arg->name === null
            && !$arg->unpack
            && $arg->value instanceof ClassConstFetch
            && $this->isName($arg->value->name, 'class')
            && $this->isName($arg->value->class, self::FOEHN_CONFIG)
        );
    }
}
