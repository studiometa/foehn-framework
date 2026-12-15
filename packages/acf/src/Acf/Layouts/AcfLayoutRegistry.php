<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Acf\Layouts;

use Studiometa\Foehn\Attributes\AsAcfBlock;
use Studiometa\Foehn\Attributes\AsAcfLayout;
use Tempest\Container\Singleton;

/**
 * The class of each flexible content layout, by layout name.
 *
 * A row of a flexible content field stores only its layout name (`acf_fc_layout`).
 * `AcfLayoutDiscovery` fills this registry with each #[AsAcfLayout] class and each
 * #[AsAcfBlock] class, so `AcfFlexibleRenderer` finds the class that renders a row.
 *
 * A block uses its block name without the `acf/` prefix. When an #[AsAcfLayout] and a
 * block have the same name, the #[AsAcfLayout] class renders the rows. Otherwise the
 * first class registered under a name keeps it.
 */
#[Singleton]
final class AcfLayoutRegistry
{
    /** @var array<string, array{attribute: AsAcfLayout|AsAcfBlock, className: class-string}> */
    private array $layouts = [];

    /**
     * Register the class of a layout.
     *
     * @param class-string $className
     */
    public function register(AsAcfLayout|AsAcfBlock $attribute, string $className): void
    {
        $current = $this->layouts[$attribute->name] ?? null;

        if ($current !== null && !($current['attribute'] instanceof AsAcfBlock && $attribute instanceof AsAcfLayout)) {
            return;
        }

        $this->layouts[$attribute->name] = ['attribute' => $attribute, 'className' => $className];
    }

    /**
     * Get the class of a layout, or null when no class has this layout name.
     *
     * @return array{attribute: AsAcfLayout|AsAcfBlock, className: class-string}|null
     */
    public function get(string $name): ?array
    {
        return $this->layouts[$name] ?? null;
    }

    /**
     * Get all the registered layouts, by layout name.
     *
     * @return array<string, array{attribute: AsAcfLayout|AsAcfBlock, className: class-string}>
     */
    public function all(): array
    {
        return $this->layouts;
    }
}
