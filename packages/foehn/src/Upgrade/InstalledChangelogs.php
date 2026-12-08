<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Upgrade;

/**
 * The installed Føhn packages that ship a `CHANGELOG.md`.
 *
 * A Føhn package is `studiometa/foehn` or a `studiometa/foehn-*` package of
 * `vendor/composer/installed.json`. Each one carries the same root `CHANGELOG.md` of
 * the monorepo, from the split. Only files are read, so this works when WordPress
 * cannot boot.
 */
final readonly class InstalledChangelogs
{
    public const string FILE = 'CHANGELOG.md';

    /**
     * @return list<array{name: string, version: ?string, path: string}> In package name
     *     order. `path` is the changelog, relative to the root; `version` is null for a
     *     version that is not a release, such as `dev-main`.
     */
    public static function in(string $root): array
    {
        $file = $root . '/vendor/composer/installed.json';
        $installed = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $packages = is_array($installed) ? $installed['packages'] ?? [] : [];
        $rows = [];

        foreach (is_array($packages) ? $packages : [] as $package) {
            $name = is_array($package) ? $package['name'] ?? null : null;
            $installPath = is_array($package) ? $package['install-path'] ?? null : null;

            if (
                !is_string($name)
                || !is_string($installPath)
                || $name !== 'studiometa/foehn' && !str_starts_with($name, 'studiometa/foehn-')
            ) {
                continue;
            }

            // install-path is relative to vendor/composer.
            $path = self::normalize('vendor/composer/' . $installPath . '/' . self::FILE);

            if (!is_file($root . '/' . $path)) {
                continue;
            }

            $version = $package['version'] ?? null;

            $rows[] = [
                'name' => $name,
                'version' => is_string($version) ? Changelog::version($version) : null,
                'path' => $path,
            ];
        }

        usort($rows, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $rows;
    }

    /**
     * Resolve `.` and `..` without touching the filesystem, so the path stays under
     * vendor/ for a symlinked path repository.
     */
    private static function normalize(string $path): string
    {
        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..' && $segments !== [] && end($segments) !== '..') {
                array_pop($segments);

                continue;
            }

            $segments[] = $segment;
        }

        return implode('/', $segments);
    }
}
