<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

use Composer\Composer;
use Composer\IO\IOInterface;
use Composer\Package\PackageInterface;
use Composer\Util\Filesystem;
use Throwable;

/**
 * Get the files of a previous package version, the base of a three-way merge.
 *
 * When this runs, `vendor/` already has the new version. The download manager of
 * Composer gets the previous one from the Composer cache, or from its dist or
 * source, into a temporary directory.
 */
final class PreviousVersions
{
    /** @var list<string> */
    private array $directories = [];

    public function __construct(
        private readonly Composer $composer,
        private readonly IOInterface $io,
    ) {}

    /**
     * Download a package version, and return its directory, or null when Composer
     * cannot get it.
     */
    public function fetch(PackageInterface $package): ?string
    {
        $directory = sys_get_temp_dir() . '/foehn-scaffold-' . bin2hex(random_bytes(8));
        $this->directories[] = $directory;

        $manager = $this->composer->getDownloadManager();
        $loop = $this->composer->getLoop();
        $package = clone $package;

        try {
            $loop->wait([$manager->download($package, $directory)]);
            $loop->wait([$manager->prepare('install', $package, $directory)]);
            $loop->wait([$manager->install($package, $directory)]);
            $loop->wait([$manager->cleanup('install', $package, $directory)]);
        } catch (Throwable $exception) {
            $this->io->writeError(sprintf(
                '  <warning>Cannot get %s %s, the base of the merge: %s</warning>',
                $package->getPrettyName(),
                $package->getPrettyVersion(),
                $exception->getMessage(),
            ));

            return null;
        }

        return $directory;
    }

    /**
     * Remove the directories of the downloaded versions.
     */
    public function cleanup(): void
    {
        $filesystem = new Filesystem();

        foreach ($this->directories as $directory) {
            // A path repository installs a symlink: remove the link, not its target.
            if (is_link($directory)) {
                unlink($directory);

                continue;
            }

            $filesystem->removeDirectory($directory);
        }

        $this->directories = [];
    }
}
