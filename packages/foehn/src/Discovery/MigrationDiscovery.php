<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Discovery;

use Studiometa\Foehn\Contracts\MigratesUp;
use Studiometa\Foehn\Discovery\Concerns\IsWpDiscovery;
use Tempest\Discovery\Discovery;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Reflection\ClassReflector;

/**
 * Discovers the classes that implement MigratesUp.
 *
 * A migration registers nothing with WordPress: `wp foehn migrate` reads the items
 * through MigrationCatalog and runs them on demand. Only the class name is kept, because
 * the name of a migration is a property of an instance.
 */
final class MigrationDiscovery implements Discovery
{
    use IsWpDiscovery;

    /**
     * Keep each concrete class that implements MigratesUp.
     *
     * @param DiscoveryLocation $location
     * @param ClassReflector $class
     */
    public function discover(DiscoveryLocation $location, ClassReflector $class): void
    {
        if (!$this->isConcrete($class) || $class->getReflection()->isInterface()) {
            return;
        }

        if (!$class->implements(MigratesUp::class)) {
            return;
        }

        $this->addItem($location, ['className' => $class->getName()]);
    }

    /**
     * Nothing to register: migrations run only when `wp foehn migrate` runs them.
     */
    public function apply(): void {}
}
