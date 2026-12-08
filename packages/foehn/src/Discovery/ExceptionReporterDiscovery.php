<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Discovery;

use Studiometa\Foehn\Contracts\ExceptionReporter;
use Studiometa\Foehn\Discovery\Concerns\IsWpDiscovery;
use Tempest\Discovery\Discovery;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Reflection\ClassReflector;

/**
 * Discovers the classes that implement ExceptionReporter.
 *
 * A reporter registers nothing with WordPress: `Errors\Reporting` reads the items and
 * resolves each reporter with the container. Only the class name is kept, so the items
 * survive the discovery cache.
 *
 * An abstract class is skipped. Føhn scans its own package too, so a concrete adapter
 * there would turn on in every project: an adapter that Føhn ships is abstract, and a
 * project extends it in its app directory.
 */
final class ExceptionReporterDiscovery implements Discovery
{
    use IsWpDiscovery;

    /**
     * Keep each concrete class that implements ExceptionReporter.
     *
     * @param DiscoveryLocation $location
     * @param ClassReflector $class
     */
    public function discover(DiscoveryLocation $location, ClassReflector $class): void
    {
        if (!$this->isConcrete($class) || $class->getReflection()->isInterface()) {
            return;
        }

        if (!$class->implements(ExceptionReporter::class)) {
            return;
        }

        $this->addItem($location, ['className' => $class->getName()]);
    }

    /**
     * Nothing to register: `Errors\Reporting` calls the reporters when it reports.
     */
    public function apply(): void {}
}
