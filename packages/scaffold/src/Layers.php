<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

/**
 * The packages that ship scaffold files, in layers, and the file that wins for
 * each destination.
 *
 * The layers come from the dependency graph: a package that requires another,
 * directly or through other packages, is a higher layer. When two packages ship
 * the same destination, the file of the higher layer replaces the other. When
 * neither package requires the other, there is no order between them, and the
 * scaffold stops: the result must not depend on the order of `composer.lock`.
 */
final readonly class Layers
{
    /**
     * @param list<string>                $order The packages that ship files, lowest layer first.
     * @param array<string, ScaffoldFile> $files The file that wins, by destination, sorted by destination.
     */
    private function __construct(
        public array $order,
        public array $files,
    ) {}

    /**
     * @param list<PackageScaffold>       $packages The packages that ship files.
     * @param array<string, list<string>> $requires The direct requirements of each installed package, by name.
     */
    public static function resolve(array $packages, array $requires): self
    {
        $closure = new DependencyClosure($requires);
        $byName = [];

        foreach ($packages as $package) {
            $byName[$package->package] = $package;
        }

        ksort($byName);

        $order = [];

        foreach (array_keys($byName) as $name) {
            self::visit($name, $byName, $closure, $order, []);
        }

        $candidates = [];

        foreach ($order as $name) {
            foreach ($byName[$name]->files as $destination => $file) {
                $candidates[$destination][] = $file;
            }
        }

        $files = [];

        foreach ($candidates as $destination => $shipped) {
            $files[$destination] = self::winner($destination, $shipped, $closure);
        }

        ksort($files);

        return new self($order, $files);
    }

    /**
     * Add a package to the order after the packages that it requires.
     *
     * @param array<string, PackageScaffold> $packages
     * @param list<string>                   $order
     * @param list<string>                   $visiting
     */
    private static function visit(
        string $name,
        array $packages,
        DependencyClosure $closure,
        array &$order,
        array $visiting,
    ): void {
        if (in_array($name, $order, true) || in_array($name, $visiting, true)) {
            return;
        }

        $visiting[] = $name;

        foreach (array_keys($packages) as $other) {
            if ($other === $name || !$closure->requires($name, $other)) {
                continue;
            }

            self::visit($other, $packages, $closure, $order, $visiting);
        }

        $order[] = $name;
    }

    /**
     * The file of the package that requires all the other packages that ship it.
     *
     * @param non-empty-list<ScaffoldFile> $shipped
     */
    private static function winner(string $destination, array $shipped, DependencyClosure $closure): ScaffoldFile
    {
        if (count($shipped) === 1) {
            return $shipped[0];
        }

        foreach ($shipped as $candidate) {
            $below = array_filter(
                $shipped,
                static fn(ScaffoldFile $other): bool => $other === $candidate
                || $closure->requires($candidate->package, $other->package),
            );

            if (count($below) === count($shipped)) {
                return $candidate;
            }
        }

        throw new ScaffoldException(sprintf(
            '%s ship "%s", and no package among them requires all the others. Make one layer require the other, or opt the file out in extra.%s of the root composer.json.',
            implode(', ', array_map(static fn(ScaffoldFile $file): string => $file->package, $shipped)),
            $destination,
            PackageScaffold::EXTRA_KEY,
        ));
    }
}
