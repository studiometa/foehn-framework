<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Migrations;

use Studiometa\Foehn\Contracts\MigratesUp;
use Studiometa\Foehn\Discovery\DiscoveryRunner;
use Studiometa\Foehn\Discovery\MigrationDiscovery;
use Tempest\Container\Container;

/**
 * The migrations discovery found, in the order `wp foehn migrate` runs them.
 *
 * The name of a migration is a property of an instance, so the catalog builds each
 * migration through the container to read it.
 */
final readonly class MigrationCatalog
{
    public function __construct(
        private DiscoveryRunner $runner,
        private Container $container,
    ) {}

    /**
     * Every migration, in natural order of its name, then by class name.
     *
     * @return list<MigratesUp>
     */
    public function all(): array
    {
        $discovery = $this->runner->getDiscoveries()[MigrationDiscovery::class] ?? null;

        if ($discovery === null) {
            return [];
        }

        $migrations = [];

        foreach ($discovery->getItems() as $item) {
            $className = is_array($item) ? $item['className'] ?? null : null;

            if (!is_string($className)) {
                continue;
            }

            $migration = $this->container->get($className);

            if (!$migration instanceof MigratesUp) {
                continue;
            }

            $migrations[] = $migration;
        }

        usort(
            $migrations,
            static fn(MigratesUp $a, MigratesUp $b): int => (
                strnatcmp($a->name, $b->name) ?: strcmp($a::class, $b::class)
            ),
        );

        return $migrations;
    }

    /**
     * The names that more than one migration has, with the class of each.
     *
     * The history records a name, so two migrations with one name cannot both be
     * recorded: `wp foehn migrate` refuses to run.
     *
     * @param list<MigratesUp> $migrations
     * @return array<string, list<class-string<MigratesUp>>>
     */
    public static function duplicates(array $migrations): array
    {
        $classes = [];

        foreach ($migrations as $migration) {
            $classes[$migration->name][] = $migration::class;
        }

        return array_filter($classes, static fn(array $names): bool => count($names) > 1);
    }
}
