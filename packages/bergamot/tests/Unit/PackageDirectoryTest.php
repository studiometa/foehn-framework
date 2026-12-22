<?php

declare(strict_types=1);

use Composer\Composer;
use Composer\Package\Package;
use Composer\Repository\InstalledArrayRepository;
use Composer\Repository\RepositoryManager;
use Composer\Installer\InstallationManager;
use Studiometa\Foehn\Bergamot\Bergamot;
use Studiometa\Foehn\Bergamot\PackageDirectory;

/**
 * A directory that looks like this package, outside any vendor directory.
 */
function bergamotPathRepository(): string
{
    $directory = bergamotTempDirectory() . '/source/foehn-bergamot';
    mkdir($directory . '/src', 0o777, true);
    touch($directory . '/src/Bergamot.php');

    return $directory;
}

describe('PackageDirectory', function () {
    it('gives the directory that Composer installed the package in, even when it is not in vendor', function () {
        $directory = bergamotPathRepository();

        // A path that goes through a link or a "..": the real path is the answer.
        expect(PackageDirectory::resolve(static fn(string $name): string => $directory . '/src/..'))->toBe(
            (string) realpath($directory),
        );

        bergamotRemoveDirectory(dirname($directory, 2));
    });

    it('asks for this package', function () {
        $asked = [];

        PackageDirectory::resolve(static function (string $name) use (&$asked): ?string {
            $asked[] = $name;

            return null;
        });

        expect($asked)->toBe(['studiometa/foehn-bergamot']);
    });

    it('falls back to the directory of the code when the package is not in the installed data', function () {
        $fallback = dirname(__DIR__, 2);

        expect(PackageDirectory::fallback())->toBe($fallback);
        expect(PackageDirectory::resolve(static fn(): ?string => null))->toBe($fallback);
        expect(PackageDirectory::resolve(static fn(): string => ''))->toBe($fallback);
        expect(PackageDirectory::resolve(static fn(): string => '/does/not/exist'))->toBe($fallback);
        expect(PackageDirectory::resolve(static function (): string {
            throw new OutOfBoundsException('Package "studiometa/foehn-bergamot" is not installed');
        }))->toBe($fallback);
        // A directory that is not this package.
        expect(PackageDirectory::resolve(static fn(): string => sys_get_temp_dir()))->toBe($fallback);
    });

    it('reads the installed data of Composer by default', function () {
        expect(PackageDirectory::resolve())->toBeString();
    });

    it('is the directory of the Bergamot runner, unless the runner gets another one', function () {
        expect(new Bergamot()->binary())->toBe(PackageDirectory::resolve() . '/bin/foehn-bergamot');
        expect(new Bergamot('/custom/')->binary())->toBe('/custom/bin/foehn-bergamot');
    });

    it('gives the directory that the installation manager of the running Composer gives', function () {
        $directory = bergamotPathRepository();
        $package = new Package('studiometa/foehn-bergamot', '1.0.0.0', '1.0.0');
        $local = new InstalledArrayRepository([$package]);
        $manager = new class($directory) extends InstallationManager {
            public function __construct(private readonly string $directory) {}

            public function getInstallPath(\Composer\Package\PackageInterface $package): ?string
            {
                return $this->directory;
            }
        };
        $repositories = new class($local) extends RepositoryManager {
            public function __construct(private readonly InstalledArrayRepository $local) {}

            public function getLocalRepository(): \Composer\Repository\InstalledRepositoryInterface
            {
                return $this->local;
            }
        };
        $composer = new Composer();
        $composer->setRepositoryManager($repositories);
        $composer->setInstallationManager($manager);

        expect(PackageDirectory::installing($composer))->toBe((string) realpath($directory));

        // The package is not in the local repository.
        $composer->setRepositoryManager(new class(new InstalledArrayRepository([])) extends RepositoryManager {
            public function __construct(private readonly InstalledArrayRepository $local) {}

            public function getLocalRepository(): \Composer\Repository\InstalledRepositoryInterface
            {
                return $this->local;
            }
        });

        expect(PackageDirectory::installing($composer))->toBe(PackageDirectory::fallback());
        // A Composer that has no repository manager: a test double, or a broken run.
        expect(PackageDirectory::installing(new Composer()))->toBe(PackageDirectory::fallback());

        bergamotRemoveDirectory(dirname($directory, 2));
    });
});
