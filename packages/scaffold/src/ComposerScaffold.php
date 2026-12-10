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
     * @param string|null                     $command       The command that runs this scaffold again, for the hints. Null when the plugin runs it at the end of a Composer command.
     *
     * @return bool Whether the files are in the state that the packages ask for.
     */
    public function run(
        array $previous = [],
        bool $check = false,
        bool $withConflicts = false,
        ?string $command = null,
    ): bool {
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
            // no file, it replaces no file of another package, and it runs no
            // migration.
            if (!$config->isAllowed($name)) {
                $this->io->writeError(sprintf(
                    '<warning>Foehn: %1$s declares extra.%2$s, but the project does not allow it. The scaffold skips it. To allow it, add "%1$s" to extra.%2$s.allowed-packages of the root composer.json.</warning>',
                    $name,
                    PackageScaffold::EXTRA_KEY,
                ));

                continue;
            }

            $scaffolds[$name] = $scaffold;
        }

        if ($scaffolds === []) {
            return true;
        }

        $layers = Layers::resolve(array_values($scaffolds), $requires);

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

        $scaffolder->write($changes, $withConflicts, self::conflictHint($command));

        if (array_filter($changes, static fn(Change $change): bool => $change->outcome === Outcome::Conflict) !== []) {
            // Only a command writes the conflict markers. It runs again with the
            // same --from-lock reference, so it compares the same versions.
            if ($previous !== []) {
                $this->io->writeError(sprintf(
                    '<warning>Foehn: the migrations did not run, because the files have conflicts. Resolve them, and run %s.</warning>',
                    $command ?? 'composer foehn:scaffold --from-lock=<ref>',
                ));
            }

            return true;
        }

        $this->migrate($layers->order, $scaffolds, $previous, $installed, $paths);

        return true;
    }

    /**
     * Run the migrations of each updated package, lowest layer first, oldest
     * version first.
     *
     * @param list<string>                    $order
     * @param array<string, PackageScaffold>  $scaffolds
     * @param array<string, PackageInterface> $previous
     * @param array<string, PackageInterface> $installed
     * @param array<string, string>           $paths
     */
    private function migrate(array $order, array $scaffolds, array $previous, array $installed, array $paths): void
    {
        $runner = new MigrationRunner(
            $this->io,
            $this->projectRoot,
            (string) $this->composer->getConfig()->get('bin-dir'),
        );

        foreach ($order as $name) {
            $from = $previous[$name] ?? null;
            $to = $installed[$name] ?? null;

            if ($from === null || $to === null || $scaffolds[$name]->migrations === []) {
                continue;
            }

            // A branch has no place in the order of the versions.
            if ($from->isDev() || $to->isDev()) {
                $this->io->writeError(sprintf(
                    '<warning>Foehn: the migrations of %s did not run: %s or %s is a development version.</warning>',
                    $name,
                    $from->getFullPrettyVersion(),
                    $to->getFullPrettyVersion(),
                ));

                continue;
            }

            foreach ($scaffolds[$name]->migrationsBetween($from->getVersion(), $to->getVersion()) as $migration) {
                $runner->run($migration, $paths[$name], $from->getPrettyVersion(), $to->getPrettyVersion());
            }
        }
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
     * How to write the conflict markers of a run that failed on a conflict.
     *
     * A command runs again with the same options, so it compares the same
     * versions. After `composer install` or `composer update`, `vendor/` already
     * has the new versions, and only `--from-lock` with the `composer.lock` of
     * before the command gives the same previous versions. The plugin does not
     * know which Git reference has that `composer.lock`.
     */
    private static function conflictHint(?string $command): string
    {
        if ($command !== null) {
            return sprintf('To write the conflict markers and resolve them by hand, run %s --conflicts.', $command);
        }

        return 'To write the conflict markers and resolve them by hand, run composer foehn:scaffold --from-lock=<ref> --conflicts, with the Git reference of the composer.lock before this command as <ref> (HEAD when you did not commit composer.lock yet).';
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
