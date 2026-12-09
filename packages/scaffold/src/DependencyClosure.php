<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

/**
 * Whether a package requires another, directly or through other packages.
 */
final class DependencyClosure
{
    /** @var array<string, array<string, true>> */
    private array $cache = [];

    /** @var array<string, list<string>> */
    private readonly array $requires;

    /**
     * @param array<string, list<string>> $requires The direct requirements of each package, by name.
     */
    public function __construct(array $requires)
    {
        $normalized = [];

        foreach ($requires as $name => $direct) {
            $normalized[strtolower($name)] = array_map(strtolower(...), $direct);
        }

        $this->requires = $normalized;
    }

    public function requires(string $package, string $dependency): bool
    {
        return array_key_exists(strtolower($dependency), $this->all(strtolower($package)));
    }

    /**
     * @return array<string, true>
     */
    private function all(string $package): array
    {
        if (array_key_exists($package, $this->cache)) {
            return $this->cache[$package];
        }

        $found = [];
        $pending = $this->direct($package);

        while ($pending !== []) {
            $next = array_pop($pending);

            if ($next === $package || array_key_exists($next, $found)) {
                continue;
            }

            $found[$next] = true;
            array_push($pending, ...$this->direct($next));
        }

        return $this->cache[$package] = $found;
    }

    /**
     * @return list<string>
     */
    private function direct(string $package): array
    {
        return $this->requires[$package] ?? [];
    }
}
