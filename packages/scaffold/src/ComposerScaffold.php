<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

use Composer\Composer;
use Composer\IO\IOInterface;
use Composer\Package\AliasPackage;
use Composer\Package\PackageInterface;

/**
 * Run the scaffold of a project with the packages that Composer installed.
 *
 * The plugin runs it after `composer install` and `composer update`, and the
 * `foehn:scaffold` command runs it on demand.
 */
final class ComposerScaffold
{
    public function __construct(
        private readonly Composer $composer,
        private readonly IOInterface $io,
        private readonly string $projectRoot,
    ) {}

    /**
     * @param array<string, PackageInterface> $previous      The previous version of each updated package, by name.
     * @param bool                            $check         Write nothing, and return false when a file is not in the expected state.
     * @param bool                            $withConflicts Write the conflict markers instead of failing.
     *
     * @return bool Whether the files are in the state that the packages ask for.
     */
    public function run(array $previous = [], bool $check = false, bool $withConflicts = false): bool
    {
        $installed = $this->installedPackages();
        $known = $installed + $this->lockedPackages();
        $config = ProjectConfig::fromExtra($this->composer->getPackage()->getExtra());

        $requires = [];
        $scaffolds = [];

        foreach ($known as $name => $package) {
            $requires[$name] = array_keys($package->getRequires());
            $scaffold = PackageScaffold::fromExtra($name, $package->getExtra());

            if ($scaffold->isEmpty()) {
                continue;
            }

            // A package that the project does not allow has no layer: it writes
            // no file, and it replaces no file of another package.
            if (!$config->isAllowed($name)) {
                $this->io->writeError(sprintf(
                    '<warning>Foehn: %1$s declares extra.%2$s, but the project does not allow it. The scaffold skips it. To allow it, add "%1$s" to extra.%2$s.allowed-packages of the root composer.json.</warning>',
                    $name,
                    PackageScaffold::EXTRA_KEY,
                ));

                continue;
            }

            $scaffolds[] = $scaffold;
        }

        if ($scaffolds === []) {
            return true;
        }

        $layers = Layers::resolve($scaffolds, $requires);

        // A file that a package of `require-dev` wins is not written in a
        // `composer install --no-dev`: the file of a lower layer must not replace it.
        $files = array_filter($layers->files, static fn(ScaffoldFile $file): bool => array_key_exists(
            $file->package,
            $installed,
        ));

        $paths = [];

        foreach ($installed as $name => $package) {
            $paths[$name] = $this->composer->getInstallationManager()->getInstallPath($package) ?? '';
        }

        $previousVersions = new PreviousVersions($this->composer, $this->io);
        $scaffolder = new Scaffolder($this->projectRoot, $config);

        try {
            $bases = $this->bases($files, $previous, $config, $previousVersions);
            $changes = $scaffolder->plan($files, $paths, $bases);
        } finally {
            $previousVersions->cleanup();
        }

        $this->io->write('<info>Foehn: ' . ($check ? 'Checking' : 'Writing') . ' the scaffold files...</info>');
        $this->report($changes, $check);

        if ($check) {
            return array_filter($changes, static fn(Change $change): bool => $change->failsCheck()) === [];
        }

        $scaffolder->write($changes, $withConflicts);

        return true;
    }

    /**
     * The file of the previous version of each `merge` file whose package was updated.
     *
     * @param array<string, ScaffoldFile>     $files
     * @param array<string, PackageInterface> $previous
     *
     * @return array<string, string>
     */
    private function bases(
        array $files,
        array $previous,
        ProjectConfig $config,
        PreviousVersions $previousVersions,
    ): array {
        $bases = [];

        foreach ($previous as $name => $package) {
            $merged = array_filter(
                $files,
                static fn(ScaffoldFile $file): bool => (
                    $file->package === $name
                    && $config->modeOf($file) === Mode::Merge
                    && !$config->isExcluded($file->destination)
                ),
            );

            $old = PackageScaffold::fromExtra($name, $package->getExtra());
            $merged = array_intersect_key($merged, $old->files);

            if ($merged === []) {
                continue;
            }

            $directory = $previousVersions->fetch($package);

            if ($directory === null) {
                continue;
            }

            foreach (array_keys($merged) as $destination) {
                $source = $directory . '/' . $old->files[$destination]->source;

                if (is_file($source)) {
                    $bases[$destination] = (string) file_get_contents($source);
                }
            }
        }

        return $bases;
    }

    /**
     * @param list<Change> $changes
     */
    private function report(array $changes, bool $check): void
    {
        foreach ($changes as $change) {
            $line = sprintf(
                '  %s: %s (%s, %s)',
                ucfirst($change->outcome->value),
                $change->file->destination,
                $change->file->package,
                $change->mode->value,
            );

            $failed = $check ? $change->failsCheck() : $change->outcome === Outcome::Conflict;

            if ($failed) {
                $this->io->writeError('<error>' . $line . '</error>');

                continue;
            }

            // A run lists what it writes. The other files are in the verbose output.
            $this->io->write(
                $line,
                true,
                !$check && $change->outcome->writes() ? IOInterface::NORMAL : IOInterface::VERBOSE,
            );
        }
    }

    /**
     * @return array<string, PackageInterface>
     */
    private function installedPackages(): array
    {
        $packages = [];

        foreach ($this->composer->getRepositoryManager()->getLocalRepository()->getPackages() as $package) {
            if ($package instanceof AliasPackage) {
                continue;
            }

            $packages[$package->getName()] = $package;
        }

        return $packages;
    }

    /**
     * The packages of `composer.lock`, dev packages included, to know the layers
     * of a `--no-dev` install.
     *
     * @return array<string, PackageInterface>
     */
    private function lockedPackages(): array
    {
        $locker = $this->composer->getLocker();

        if (!$locker->isLocked()) {
            return [];
        }

        $packages = [];

        foreach ($locker->getLockedRepository(true)->getPackages() as $package) {
            if ($package instanceof AliasPackage) {
                continue;
            }

            $packages[$package->getName()] = $package;
        }

        return $packages;
    }
}
