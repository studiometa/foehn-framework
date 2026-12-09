<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

use Composer\Composer;
use Composer\Package\AliasPackage;
use Composer\Package\Loader\ArrayLoader;
use Composer\Package\PackageInterface;
use Composer\Util\ProcessExecutor;
use JsonException;

/**
 * The packages that changed between the `composer.lock` of a Git reference and
 * the current one.
 *
 * Renovate runs `composer update` with `--no-plugins`, so the plugin does not
 * see the update. The previous versions come from the `composer.lock` of the last
 * commit instead: `composer foehn:scaffold --from-lock=HEAD` then applies the
 * changes of the update, as the plugin would.
 */
final class LockComparison
{
    public function __construct(
        private readonly Composer $composer,
        private readonly string $projectRoot,
    ) {}

    /**
     * The version in the `composer.lock` of `$reference` of each package that
     * this `composer.lock` changes, by name.
     *
     * @return array<string, PackageInterface>
     */
    public function previousVersions(string $reference): array
    {
        $installed = $this->installedVersionsOfLock();
        $previous = [];

        foreach ($this->packagesAt($reference) as $name => $package) {
            $current = $installed[$name] ?? null;

            if ($current === null || self::sameVersion($package, $current)) {
                continue;
            }

            $previous[$name] = $package;
        }

        return $previous;
    }

    /**
     * The installed packages, after a check that `vendor/` has the versions of
     * `composer.lock`: the scaffold reads the new files in `vendor/`.
     *
     * @return array<string, PackageInterface>
     */
    private function installedVersionsOfLock(): array
    {
        $installed = [];

        foreach ($this->composer->getRepositoryManager()->getLocalRepository()->getPackages() as $package) {
            if ($package instanceof AliasPackage) {
                continue;
            }

            $installed[$package->getName()] = $package;
        }

        $locker = $this->composer->getLocker();

        if (!$locker->isLocked()) {
            throw new ScaffoldException('--from-lock needs a composer.lock.');
        }

        foreach ($locker->getLockedRepository(true)->getPackages() as $locked) {
            $package = $installed[$locked->getName()] ?? null;

            if ($locked instanceof AliasPackage || $package === null || self::sameVersion($locked, $package)) {
                continue;
            }

            throw new ScaffoldException(sprintf(
                'vendor/ has %s %s, and composer.lock has %s. Run composer install first.',
                $package->getPrettyName(),
                $package->getFullPrettyVersion(),
                $locked->getFullPrettyVersion(),
            ));
        }

        return $installed;
    }

    /**
     * The packages of the `composer.lock` of a Git reference, dev packages included.
     *
     * @return array<string, PackageInterface>
     */
    private function packagesAt(string $reference): array
    {
        $process = new ProcessExecutor();
        $output = '';

        // `./` makes the path relative to the project, which can be a folder of
        // the repository.
        $code = $process->execute(['git', 'show', $reference . ':./composer.lock'], $output, $this->projectRoot);

        if ($code !== 0) {
            throw new ScaffoldException(sprintf(
                'Cannot read composer.lock at %s: %s',
                $reference,
                trim($process->getErrorOutput()),
            ));
        }

        try {
            $lock = json_decode((string) $output, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new ScaffoldException(sprintf(
                'Cannot read composer.lock at %s: %s',
                $reference,
                $exception->getMessage(),
            ));
        }

        $loader = new ArrayLoader();
        $packages = [];

        foreach (['packages', 'packages-dev'] as $section) {
            $locked = is_array($lock) ? $lock[$section] ?? [] : [];

            foreach (is_array($locked) ? $locked : [] as $data) {
                $package = $loader->load($data);
                $packages[$package->getName()] = $package;
            }
        }

        return $packages;
    }

    private static function sameVersion(PackageInterface $one, PackageInterface $other): bool
    {
        return (
            $one->getVersion() === $other->getVersion()
            && $one->getSourceReference() === $other->getSourceReference()
            && $one->getDistReference() === $other->getDistReference()
        );
    }
}
