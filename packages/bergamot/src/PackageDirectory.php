<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Bergamot;

use Closure;
use Composer\Composer;
use Composer\InstalledVersions;
use Throwable;

/**
 * The directory of this package, where `bin/` and `models/` are.
 *
 * Composer knows where it installed a package: `vendor/studiometa/foehn-bergamot` for a package that it downloads,
 * and the directory of the source for a path repository that it links. The directory of the code that runs
 * ({@see self::fallback()}) is the same directory most of the time, but a path repository that Composer copies or links from outside of
 * `vendor/` makes the two differ. The installed data of Composer is the source of truth, and the directory
 * of the code is the fallback.
 */
final readonly class PackageDirectory
{
    public const string NAME = 'studiometa/foehn-bergamot';

    /**
     * The directory that Composer installed the package in, as the installed data of Composer says.
     *
     * Under WP-CLI, `Composer\InstalledVersions` can be the one of the WP-CLI Phar, which does not know the package:
     * the directory of the code is the answer then.
     *
     * @param (Closure(string): (string|null))|null $installPath Gives the install path of a package. Tests set it.
     */
    public static function resolve(?Closure $installPath = null): string
    {
        $installPath ??= static fn(string $name): ?string => class_exists(InstalledVersions::class)
            ? InstalledVersions::getInstallPath($name)
            : null;

        try {
            return self::valid($installPath(self::NAME)) ?? self::fallback();
        } catch (Throwable) {
            // The package is not in the installed data of Composer: this is not a Composer install, or it is the
            // data of another project.
            return self::fallback();
        }
    }

    /**
     * The directory that the installation manager of a running Composer gives to the package.
     *
     * A plugin runs while Composer installs or updates packages, and the installed data that PHP loaded is the one
     * from before. The local repository of the running Composer has the new data.
     */
    public static function installing(Composer $composer): string
    {
        try {
            $package = $composer->getRepositoryManager()->getLocalRepository()->findPackage(self::NAME, '*');

            return (
                self::valid(
                    $package === null ? null : $composer->getInstallationManager()->getInstallPath($package),
                ) ?? self::fallback()
            );
        } catch (Throwable) {
            return self::fallback();
        }
    }

    /**
     * The directory of the code that runs.
     */
    public static function fallback(): string
    {
        return dirname(__DIR__);
    }

    /**
     * The real path of a directory that has the code of this package, or null.
     */
    private static function valid(?string $path): ?string
    {
        $real = $path === null || $path === '' ? false : realpath($path);

        return $real !== false && is_file($real . '/src/Bergamot.php') ? $real : null;
    }
}
