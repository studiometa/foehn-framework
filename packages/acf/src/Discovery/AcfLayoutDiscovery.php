<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Discovery;

use Studiometa\Foehn\Acf\Layouts\AcfLayoutRegistry;
use Studiometa\Foehn\Attributes\AsAcfBlock;
use Studiometa\Foehn\Attributes\AsAcfLayout;
use Studiometa\Foehn\Attributes\AsDiscovery;
use Studiometa\Foehn\Contracts\AcfBlockInterface;
use Studiometa\Foehn\Contracts\AcfLayoutInterface;
use Studiometa\Foehn\Discovery\Concerns\IsWpDiscovery;
use Tempest\Discovery\Discovery;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Reflection\ClassReflector;

/**
 * Discovers the classes that can render a row of a flexible content field.
 *
 * Each #[AsAcfLayout] class, and each #[AsAcfBlock] class, because an ACF block can
 * be a layout too. ACF registers nothing for them: a flexible content field lists
 * its layouts in its own fields, with `AcfLayouts::of()`. This discovery only fills
 * `AcfLayoutRegistry`, so `flexible()` finds the class of each row.
 *
 * An #[AsAcfBlock] class that does not implement AcfBlockInterface is reported by
 * `AcfBlockDiscovery`, so it is only skipped here.
 */
#[AsDiscovery(phase: DiscoveryPhase::Main)]
final class AcfLayoutDiscovery implements Discovery
{
    use IsWpDiscovery;

    public function __construct(
        private readonly AcfLayoutRegistry $registry,
        private readonly DiscoveryProblems $problems,
    ) {}

    /**
     * Discover ACF layout and ACF block attributes on classes.
     */
    public function discover(DiscoveryLocation $location, ClassReflector $class): void
    {
        if (!$this->isConcrete($class)) {
            return;
        }

        $layout = $class->getAttribute(AsAcfLayout::class);

        if ($layout !== null) {
            $this->discoverLayout($location, $class, $layout);

            return;
        }

        $block = $class->getAttribute(AsAcfBlock::class);

        if ($block !== null && $class->implements(AcfBlockInterface::class)) {
            $this->addItem($location, [
                'attribute' => $block,
                'className' => $class->getName(),
            ]);
        }
    }

    /**
     * Fill the layout registry.
     */
    public function apply(): void
    {
        foreach ($this->getItems() as $item) {
            $attribute = is_array($item) ? $item['attribute'] ?? null : null;
            $className = is_array($item) ? $item['className'] ?? null : null;

            if (!($attribute instanceof AsAcfLayout || $attribute instanceof AsAcfBlock) || !is_string($className)) {
                continue;
            }

            /** @var class-string $className */
            $this->registry->register($attribute, $className);
        }
    }

    private function discoverLayout(DiscoveryLocation $location, ClassReflector $class, AsAcfLayout $layout): void
    {
        if (!$class->implements(AcfLayoutInterface::class)) {
            $this->problems->report(
                $location,
                $class->getName(),
                '#[AsAcfLayout]',
                sprintf(
                    '%s has #[AsAcfLayout] but does not implement %s, so the layout is not registered.',
                    $class->getName(),
                    AcfLayoutInterface::class,
                ),
                sprintf('Declare %s with `implements \\%s`.', $class->getName(), AcfLayoutInterface::class),
            );

            return;
        }

        $this->addItem($location, [
            'attribute' => $layout,
            'className' => $class->getName(),
        ]);
    }
}
