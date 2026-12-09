<?php

declare(strict_types=1);

use Composer\Composer;
use Composer\Config;
use Composer\DependencyResolver\Operation\UpdateOperation;
use Composer\Installer\InstallationManager;
use Composer\Installer\PackageEvent;
use Composer\Installer\PackageEvents;
use Composer\IO\BufferIO;
use Composer\Json\JsonFile;
use Composer\Package\Link;
use Composer\Package\Locker;
use Composer\Package\Package;
use Composer\Package\PackageInterface;
use Composer\Package\RootPackage;
use Composer\Repository\InstalledArrayRepository;
use Composer\Repository\RepositoryManager;
use Composer\Script\Event;
use Composer\Script\ScriptEvents;
use Composer\Semver\Constraint\Constraint;
use Composer\Util\HttpDownloader;
use Composer\Util\Loop;
use Studiometa\FoehnScaffold\ComposerScaffold;
use Studiometa\FoehnScaffold\Plugin;
use Studiometa\FoehnScaffold\ScaffoldException;
use Symfony\Component\Console\Output\OutputInterface;

beforeEach(function () {
    $this->io = new BufferIO('', OutputInterface::VERBOSITY_VERBOSE);
    $this->root = scaffoldDirectory();
    $this->vendor = $this->root . '/vendor';

    /**
     * A package installed in vendor/, with its files.
     *
     * @param array<string, mixed>  $scaffold The `extra.foehn-scaffold` of the package.
     * @param array<string, string> $files
     * @param list<string>          $requires
     */
    $this->package = function (string $name, array $scaffold, array $files = [], array $requires = []): Package {
        $package = new Package($name, '1.0.0.0', '1.0.0');
        $package->setExtra(['foehn-scaffold' => $scaffold]);
        $package->setRequires(array_combine($requires, array_map(
            static fn(string $target): Link => new Link($name, $target, new Constraint('>=', '0.0.0.0')),
            $requires,
        )));

        foreach ($files as $path => $contents) {
            writeFile($this->vendor . '/' . $name . '/' . $path, $contents);
        }

        return $package;
    };

    /**
     * A real Composer, assembled from its own objects: the scaffold asks it for the
     * installed packages, their paths, the lock and the extra of the project.
     *
     * @param list<PackageInterface> $packages
     * @param array<string, mixed>   $extra    The project allows the `acme/*` packages, unless it sets `allowed-packages`.
     */
    $this->composer = function (array $packages, array $extra = []): Composer {
        $extra['foehn-scaffold']['allowed-packages'] ??= ['acme/*'];
        $composer = new Composer();
        $config = new Config(false, $this->root);
        $config->merge(['config' => ['vendor-dir' => $this->vendor]]);
        $composer->setConfig($config);

        $root = new RootPackage('acme/project', '1.0.0.0', '1.0.0');
        $root->setExtra($extra);
        $composer->setPackage($root);

        $httpDownloader = new HttpDownloader($this->io, $config);
        $repositoryManager = new RepositoryManager($this->io, $config, $httpDownloader);
        $repositoryManager->setLocalRepository(new InstalledArrayRepository($packages));
        $composer->setRepositoryManager($repositoryManager);

        $installationManager = new class(new Loop($httpDownloader), $this->io) extends InstallationManager {
            public string $vendor = '';

            public function getInstallPath(PackageInterface $package): ?string
            {
                return $this->vendor . '/' . $package->getName();
            }
        };
        $installationManager->vendor = $this->vendor;
        $composer->setInstallationManager($installationManager);
        $composer->setLocker(
            new Locker($this->io, new JsonFile($this->root . '/composer.lock'), $installationManager, '{}'),
        );

        return $composer;
    };
});

afterEach(function () {
    removeDirectory($this->root);
    putenv('COMPOSER');
});

describe('ComposerScaffold', function () {
    it('does nothing when no package ships a file', function () {
        $composer = ($this->composer)([new Package('acme/other', '1.0.0.0', '1.0.0')]);

        expect(new ComposerScaffold($composer, $this->io, $this->root)->run())->toBeTrue();
        expect($this->io->getOutput())->toBe('');
    });

    it('writes the files of the layers, and lists them', function () {
        $composer = ($this->composer)([
            ($this->package)(
                'acme/base',
                ['files' => ['a.txt' => 'a.txt', 'b.txt' => 'b.txt']],
                [
                    'a.txt' => "base a\n",
                    'b.txt' => "base b\n",
                ],
            ),
            ($this->package)('acme/layer', ['files' => ['a.txt' => 'a.txt']], ['a.txt' => "layer a\n"], ['acme/base']),
        ]);

        expect(new ComposerScaffold($composer, $this->io, $this->root)->run())->toBeTrue();

        expect(file_get_contents($this->root . '/a.txt'))->toBe("layer a\n");
        expect(file_get_contents($this->root . '/b.txt'))->toBe("base b\n");
        expect($this->io->getOutput())
            ->toContain('Foehn: Writing the scaffold files...')
            ->toContain('Created: a.txt (acme/layer, managed)');
    });

    it('checks the files and writes nothing', function () {
        $composer = ($this->composer)([
            ($this->package)('acme/base', ['files' => ['a.txt' => 'a.txt']], ['a.txt' => "base\n"]),
        ]);

        expect(new ComposerScaffold($composer, $this->io, $this->root)->run(check: true))->toBeFalse();
        expect(file_exists($this->root . '/a.txt'))->toBeFalse();
        expect($this->io->getOutput())->toContain('Created: a.txt (acme/base, managed)');
    });

    it('skips a package that the project does not allow, and tells how to allow it', function () {
        $composer = ($this->composer)([
            ($this->package)('acme/base', ['files' => ['a.txt' => 'a.txt']], ['a.txt' => "base\n"]),
            ($this->package)(
                'acme/layer',
                ['files' => ['a.txt' => 'a.txt', 'b.txt' => 'b.txt']],
                [
                    'a.txt' => "layer a\n",
                    'b.txt' => "layer b\n",
                ],
                ['acme/base'],
            ),
        ], ['foehn-scaffold' => ['allowed-packages' => ['acme/base']]]);

        expect(new ComposerScaffold($composer, $this->io, $this->root)->run())->toBeTrue();

        // The package that is not allowed does not replace the file of the lower layer.
        expect(file_get_contents($this->root . '/a.txt'))->toBe("base\n");
        expect(file_exists($this->root . '/b.txt'))->toBeFalse();
        expect($this->io->getOutput())
            ->toContain('Foehn: acme/layer declares extra.foehn-scaffold, but the project does not allow it.')
            ->toContain('add "acme/layer" to extra.foehn-scaffold.allowed-packages')
            ->not->toContain('acme/base declares');
    });

    it('does not fail the check for a package that the project does not allow', function () {
        $composer = ($this->composer)([
            ($this->package)('acme/base', ['files' => ['a.txt' => 'a.txt']], ['a.txt' => "base\n"]),
        ], ['foehn-scaffold' => ['allowed-packages' => []]]);

        expect(new ComposerScaffold($composer, $this->io, $this->root)->run(check: true))->toBeTrue();
        expect(file_exists($this->root . '/a.txt'))->toBeFalse();
        expect($this->io->getOutput())->toContain('Foehn: acme/base declares extra.foehn-scaffold');
    });

    it('allows the studiometa/foehn-* packages with no configuration', function () {
        $composer = ($this->composer)([
            ($this->package)('studiometa/foehn-base', ['files' => ['a.txt' => 'a.txt']], ['a.txt' => "base\n"]),
        ], ['foehn-scaffold' => ['allowed-packages' => []]]);

        expect(new ComposerScaffold($composer, $this->io, $this->root)->run())->toBeTrue();
        expect(file_get_contents($this->root . '/a.txt'))->toBe("base\n");
        expect($this->io->getOutput())->not->toContain('does not allow');
    });

    it('reads the configuration of the project', function () {
        $composer = ($this->composer)([($this->package)(
            'acme/base',
            ['files' => ['a.txt' => 'a.txt']],
            ['a.txt' => "base\n"],
        )], ['foehn-scaffold' => ['files' => ['a.txt' => false]]]);

        expect(new ComposerScaffold($composer, $this->io, $this->root)->run(check: true))->toBeTrue();
        expect($this->io->getOutput())->toContain('Excluded: a.txt (acme/base, managed)');
    });
});

describe('Plugin', function () {
    it('subscribes to the update of each package and to the end of the command', function () {
        expect(Plugin::getSubscribedEvents())->toBe([
            PackageEvents::POST_PACKAGE_UPDATE => 'onPostPackageUpdate',
            ScriptEvents::POST_INSTALL_CMD => 'onPostCommand',
            ScriptEvents::POST_UPDATE_CMD => 'onPostCommand',
        ]);
    });

    it('writes the files at the end of the command', function () {
        $composer = ($this->composer)([
            ($this->package)('acme/base', ['files' => ['a.txt' => 'a.txt']], ['a.txt' => "base\n"]),
        ]);
        writeFile($this->root . '/composer.json', '{}');
        putenv('COMPOSER=' . $this->root . '/composer.json');

        $plugin = new Plugin();
        $plugin->activate($composer, $this->io);
        $plugin->onPostCommand(new Event(ScriptEvents::POST_INSTALL_CMD, $composer, $this->io));

        expect(file_get_contents($this->root . '/a.txt'))->toBe("base\n");
        expect(Plugin::projectRoot())->toBe(realpath($this->root));
    });

    it('fails the command when the scaffold cannot be applied', function () {
        $composer = ($this->composer)([
            ($this->package)('acme/one', ['files' => ['a.txt' => 'a.txt']], ['a.txt' => "one\n"]),
            ($this->package)('acme/two', ['files' => ['a.txt' => 'a.txt']], ['a.txt' => "two\n"]),
        ]);
        writeFile($this->root . '/composer.json', '{}');
        putenv('COMPOSER=' . $this->root . '/composer.json');

        $plugin = new Plugin();
        $plugin->activate($composer, $this->io);
        $plugin->onPostCommand(new Event(ScriptEvents::POST_UPDATE_CMD, $composer, $this->io));
    })->throws(ScaffoldException::class, 'no package among them requires all the others');

    it('records the previous version of an updated package', function () {
        $composer = ($this->composer)([]);
        $initial = new Package('acme/base', '1.0.0.0', '1.0.0');
        $target = new Package('acme/base', '1.1.0.0', '1.1.0');
        $operation = new UpdateOperation($initial, $target);

        $plugin = new Plugin();
        $plugin->activate($composer, $this->io);
        $plugin->onPostPackageUpdate(
            new PackageEvent(
                PackageEvents::POST_PACKAGE_UPDATE,
                $composer,
                $this->io,
                true,
                new InstalledArrayRepository(),
                [$operation],
                $operation,
            ),
        );

        $previous = new ReflectionProperty(Plugin::class, 'previous')->getValue($plugin);

        expect($previous)->toBe(['acme/base' => $initial]);
    });
});
