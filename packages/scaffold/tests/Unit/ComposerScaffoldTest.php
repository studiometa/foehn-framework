<?php

declare(strict_types=1);

use Composer\Command\BaseCommand;
use Composer\Composer;
use Composer\Config;
use Composer\DependencyResolver\Operation\InstallOperation;
use Composer\DependencyResolver\Operation\UpdateOperation;
use Composer\EventDispatcher\EventDispatcher;
use Composer\Factory;
use Composer\Installer\InstallationManager;
use Composer\Installer\PackageEvent;
use Composer\Installer\PackageEvents;
use Composer\IO\BufferIO;
use Composer\Json\JsonFile;
use Composer\Package\AliasPackage;
use Composer\Package\Link;
use Composer\Package\Locker;
use Composer\Package\Package;
use Composer\Package\PackageInterface;
use Composer\Package\RootPackage;
use Composer\Plugin\Capability\CommandProvider as CommandProviderCapability;
use Composer\Repository\InstalledArrayRepository;
use Composer\Repository\RepositoryManager;
use Composer\Script\Event;
use Composer\Script\ScriptEvents;
use Composer\Semver\Constraint\Constraint;
use Composer\Util\HttpDownloader;
use Composer\Util\Loop;
use Composer\Util\ProcessExecutor;
use Studiometa\FoehnScaffold\Command\ScaffoldCommand;
use Studiometa\FoehnScaffold\CommandProvider;
use Studiometa\FoehnScaffold\ComposerScaffold;
use Studiometa\FoehnScaffold\Plugin;
use Studiometa\FoehnScaffold\ScaffoldException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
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
        $config->merge(['config' => [
            'vendor-dir' => $this->vendor,
            'home' => $this->root . '/.composer',
            'cache-dir' => $this->root . '/.composer/cache',
        ]]);
        $composer->setConfig($config);

        $root = new RootPackage('acme/project', '1.0.0.0', '1.0.0');
        $root->setExtra($extra);
        $composer->setPackage($root);

        $httpDownloader = new HttpDownloader($this->io, $config);
        $process = new ProcessExecutor($this->io);
        $composer->setLoop(new Loop($httpDownloader, $process));
        $composer->setEventDispatcher(new EventDispatcher($composer, $this->io, $process));
        $composer->setDownloadManager(new Factory()->createDownloadManager(
            $this->io,
            $config,
            $httpDownloader,
            $process,
        ));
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

    /**
     * The previous version of a package, in a path repository: the scaffold gets
     * its files through the download manager of Composer.
     *
     * @param array<string, mixed>  $scaffold
     * @param array<string, string> $files
     * @param array<string, mixed>  $transport The transport options of the path repository.
     */
    $this->previous = function (string $name, array $scaffold, array $files, array $transport = []): Package {
        $directory = $this->root . '/previous/' . $name;
        $package = new Package($name, '0.9.0.0', '0.9.0');
        $package->setExtra(['foehn-scaffold' => $scaffold]);
        $package->setDistType('path');
        $package->setDistUrl($directory);
        $package->setTransportOptions($transport);
        mkdir($directory, 0o777, true);

        foreach ($files as $path => $contents) {
            writeFile($directory . '/' . $path, $contents);
        }

        return $package;
    };

    /**
     * Run `composer foehn:scaffold` in this process, and return its exit code.
     *
     * @param array<string, mixed> $options
     */
    $this->command = function (Composer $composer, array $options = []): int {
        writeFile($this->root . '/composer.json', '{}');
        putenv('COMPOSER=' . $this->root . '/composer.json');

        $command = new ScaffoldCommand();
        $command->setComposer($composer);
        $command->setIO($this->io);

        return $command->run(new ArrayInput($options), new NullOutput());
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

    it('merges the change of an updated package with the previous version as the base', function () {
        $merge = ['files' => ['m.txt' => ['source' => 'm.txt', 'mode' => 'merge']]];
        $composer = ($this->composer)([($this->package)('acme/base', $merge, ['m.txt' => "one\ntwo 2\nthree\n"])]);
        $previous = ($this->previous)('acme/base', $merge, ['m.txt' => "one\ntwo\nthree\n"]);
        writeFile($this->root . '/m.txt', "one\ntwo\nthree\nproject\n");

        expect(new ComposerScaffold($composer, $this->io, $this->root)->run(['acme/base' => $previous]))->toBeTrue();

        expect(file_get_contents($this->root . '/m.txt'))->toBe("one\ntwo 2\nthree\nproject\n");
        expect($this->io->getOutput())->toContain('Merged: m.txt (acme/base, merge)');
        // The previous version is a symlink to the path repository: the cleanup removes the link only.
        expect(file_get_contents($this->root . '/previous/acme/base/m.txt'))->toBe("one\ntwo\nthree\n");
    });

    it('removes the copy of a previous version after the run', function () {
        $merge = ['files' => ['m.txt' => ['source' => 'm.txt', 'mode' => 'merge']]];
        $composer = ($this->composer)([($this->package)('acme/base', $merge, ['m.txt' => "one\ntwo 2\n"])]);
        $previous = ($this->previous)('acme/base', $merge, ['m.txt' => "one\ntwo\n"], ['symlink' => false]);
        writeFile($this->root . '/m.txt', "zero\none\ntwo\n");
        $before = glob(sys_get_temp_dir() . '/foehn-scaffold-*');

        new ComposerScaffold($composer, $this->io, $this->root)->run(['acme/base' => $previous]);

        expect(file_get_contents($this->root . '/m.txt'))->toBe("zero\none\ntwo 2\n");
        expect(glob(sys_get_temp_dir() . '/foehn-scaffold-*'))->toBe($before);
    });

    it('keeps the file of the project when it cannot get the previous version', function () {
        $merge = ['files' => ['m.txt' => ['source' => 'm.txt', 'mode' => 'merge']]];
        $composer = ($this->composer)([($this->package)('acme/base', $merge, ['m.txt' => "new\n"])]);
        $previous = ($this->previous)('acme/base', $merge, []);
        removeDirectory($this->root . '/previous/acme/base');
        writeFile($this->root . '/m.txt', "project\n");

        expect(new ComposerScaffold($composer, $this->io, $this->root)->run(['acme/base' => $previous]))->toBeTrue();

        expect(file_get_contents($this->root . '/m.txt'))->toBe("project\n");
        expect($this->io->getOutput())
            ->toContain('Cannot get acme/base 0.9.0, the base of the merge')
            ->toContain('Kept: m.txt (acme/base, merge)');
    });

    it('gets no previous version when the package has no merge file in both versions', function () {
        $composer = ($this->composer)([
            ($this->package)(
                'acme/base',
                [
                    'files' => [
                        'a.txt' => 'a.txt',
                        'm.txt' => [
                            'source' => 'm.txt',
                            'mode' => 'merge',
                        ],
                    ],
                ],
                ['a.txt' => "a\n", 'm.txt' => "m\n"],
            ),
        ]);
        // m.txt is new in this version: there is no base, and nothing to download.
        $previous = ($this->previous)('acme/base', ['files' => ['a.txt' => 'a.txt']], ['a.txt' => "a\n"]);
        removeDirectory($this->root . '/previous/acme/base');
        writeFile($this->root . '/m.txt', "project\n");

        expect(new ComposerScaffold($composer, $this->io, $this->root)->run(['acme/base' => $previous]))->toBeTrue();
        expect($this->io->getOutput())->not->toContain('Cannot get');
    });

    it('does not take a base that the previous version does not have', function () {
        $merge = ['files' => ['m.txt' => ['source' => 'm.txt', 'mode' => 'merge']]];
        $composer = ($this->composer)([($this->package)('acme/base', $merge, ['m.txt' => "new\n"])]);
        $previous = ($this->previous)('acme/base', $merge, []);
        writeFile($this->root . '/m.txt', "project\n");

        expect(new ComposerScaffold($composer, $this->io, $this->root)->run(['acme/base' => $previous]))->toBeTrue();
        expect(file_get_contents($this->root . '/m.txt'))->toBe("project\n");
        expect($this->io->getOutput())->toContain('Kept: m.txt (acme/base, merge)');
    });

    it('skips the aliases of the installed and the locked packages', function () {
        $base = ($this->package)('acme/base', ['files' => ['a.txt' => 'a.txt']], ['a.txt' => "base\n"]);
        $composer = ($this->composer)([$base, new AliasPackage($base, '9999999-dev', 'dev-main')]);
        writeFile(
            $this->root . '/composer.lock',
            (string) json_encode([
                'packages' => [[
                    'name' => 'acme/base',
                    'version' => '1.0.0',
                    'extra' => ['foehn-scaffold' => ['files' => ['a.txt' => 'a.txt']]],
                ]],
                'packages-dev' => [[
                    'name' => 'acme/dev',
                    'version' => '1.0.0',
                    'require' => ['acme/base' => '*'],
                    'extra' => ['foehn-scaffold' => ['files' => ['a.txt' => 'a.txt']]],
                ]],
                'aliases' => [[
                    'package' => 'acme/base',
                    'version' => '1.0.0.0',
                    'alias' => '1.1.0',
                    'alias_normalized' => '1.1.0.0',
                ]],
            ]),
        );

        expect(new ComposerScaffold($composer, $this->io, $this->root)->run())->toBeTrue();

        // acme/dev of require-dev wins a.txt, but it is not installed: the file of acme/base is not written.
        expect(file_exists($this->root . '/a.txt'))->toBeFalse();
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

    it('tells how to write the conflict markers with the composer.lock before the command', function () {
        $merge = ['files' => ['m.txt' => ['source' => 'm.txt', 'mode' => 'merge']]];
        $composer = ($this->composer)([($this->package)('acme/base', $merge, ['m.txt' => "level = 2\n"])]);
        $previous = ($this->previous)('acme/base', $merge, ['m.txt' => "level = 1\n"]);
        writeFile($this->root . '/m.txt', "level = 5\n");
        writeFile($this->root . '/composer.json', '{}');
        putenv('COMPOSER=' . $this->root . '/composer.json');

        $plugin = new Plugin();
        $plugin->activate($composer, $this->io);
        $operation = new UpdateOperation(
            $previous,
            $composer->getRepositoryManager()->getLocalRepository()->getPackages()[0],
        );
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

        // vendor/ already has the new version: a new composer update has nothing to merge.
        expect(fn() => $plugin->onPostCommand(new Event(ScriptEvents::POST_UPDATE_CMD, $composer, $this->io)))
            ->toThrow(
                ScaffoldException::class,
                'The scaffold has a conflict in m.txt. No file was written. To write the conflict markers and resolve them by hand, run composer foehn:scaffold --from-lock=<ref> --conflicts, with the Git reference of the composer.lock before this command as <ref> (HEAD when you did not commit composer.lock yet).',
            );
        expect(file_get_contents($this->root . '/m.txt'))->toBe("level = 5\n");
    });

    it('ignores the operations that are not an update', function () {
        $composer = ($this->composer)([]);
        $operation = new InstallOperation(new Package('acme/base', '1.0.0.0', '1.0.0'));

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

        expect(new ReflectionProperty(Plugin::class, 'previous')->getValue($plugin))->toBe([]);
    });

    it('adds the foehn:scaffold command', function () {
        $composer = ($this->composer)([]);
        $plugin = new Plugin();
        $plugin->activate($composer, $this->io);
        $plugin->deactivate($composer, $this->io);
        $plugin->uninstall($composer, $this->io);

        expect($plugin->getCapabilities())->toBe([
            CommandProviderCapability::class => CommandProvider::class,
        ]);
        expect(array_map(
            static fn(BaseCommand $command): ?string => $command->getName(),
            new CommandProvider()->getCommands(),
        ))->toBe(['foehn:scaffold']);
    });
});

describe('ScaffoldCommand', function () {
    it('writes the files', function () {
        $composer = ($this->composer)([
            ($this->package)('acme/base', ['files' => ['a.txt' => 'a.txt']], ['a.txt' => "base\n"]),
        ]);

        expect(($this->command)($composer))->toBe(0);
        expect(file_get_contents($this->root . '/a.txt'))->toBe("base\n");
    });

    it('fails the check when a file is not in the expected state', function () {
        $composer = ($this->composer)([
            ($this->package)('acme/base', ['files' => ['a.txt' => 'a.txt']], ['a.txt' => "base\n"]),
        ]);

        expect(($this->command)($composer, ['--check' => true]))->toBe(1);
        expect(file_exists($this->root . '/a.txt'))->toBeFalse();
        expect($this->io->getOutput())
            ->toContain('Foehn: the files above are not in the state that the packages ask for.');
    });

    it('fails with the message of the scaffold', function () {
        $composer = ($this->composer)([
            ($this->package)('acme/one', ['files' => ['a.txt' => 'a.txt']], ['a.txt' => "one\n"]),
            ($this->package)('acme/two', ['files' => ['a.txt' => 'a.txt']], ['a.txt' => "two\n"]),
        ]);

        expect(($this->command)($composer))->toBe(1);
        expect($this->io->getOutput())->toContain('no package among them requires all the others');
    });

    it('writes the conflict markers with --conflicts', function () {
        $composer = ($this->composer)([
            ($this->package)(
                'acme/base',
                ['files' => ['m.txt' => ['source' => 'm.txt', 'mode' => 'merge']]],
                [
                    'm.txt' => "new\n",
                ],
            ),
        ]);
        $markers = "<<<<<<< project\nmine\n=======\ntheirs\n>>>>>>> acme/base\n";
        writeFile($this->root . '/m.txt', $markers);

        expect(($this->command)($composer))->toBe(1);
        expect($this->io->getOutput())
            ->toContain(
                'To write the conflict markers and resolve them by hand, run composer foehn:scaffold --conflicts.',
            )
            ->not->toContain('--from-lock');
        expect(($this->command)($composer, ['--conflicts' => true]))->toBe(0);
        expect(file_get_contents($this->root . '/m.txt'))->toBe($markers);
    });
});

describe('ScaffoldCommand --from-lock', function () {
    beforeEach(function () {
        $this->merge = ['files' => ['m.txt' => ['source' => 'm.txt', 'mode' => 'merge']]];

        $this->git = function (string ...$arguments): void {
            $process = new ProcessExecutor();
            $output = '';
            $code = $process->execute(
                ['git', '-c', 'user.name=Test', '-c', 'user.email=test@example.com', ...$arguments],
                $output,
                $this->root,
            );

            expect($code)->toBe(0, $process->getErrorOutput());
        };

        /**
         * Write a composer.lock with acme/base at this version, and acme/other
         * that does not change.
         */
        $this->lock = function (string $version): void {
            writeFile(
                $this->root . '/composer.lock',
                (string) json_encode([
                    'packages' => [
                        [
                            'name' => 'acme/base',
                            'version' => $version,
                            'dist' => ['type' => 'path', 'url' => $this->root . '/previous/acme/base'],
                            'extra' => ['foehn-scaffold' => $this->merge],
                        ],
                        ['name' => 'acme/other', 'version' => '1.0.0'],
                        // The update removed acme/removed: only the lock of the reference has it.
                        ...($version === '0.9.0' ? [['name' => 'acme/removed', 'version' => '1.0.0']] : []),
                    ],
                    // A dev package that `composer install --no-dev` leaves out of vendor/.
                    'packages-dev' => [['name' => 'acme/tools', 'version' => '1.0.0']],
                    'aliases' => [[
                        'package' => 'acme/other',
                        'version' => '1.0.0.0',
                        'alias' => '1.1.0',
                        'alias_normalized' => '1.1.0.0',
                    ]],
                ]),
            );
        };

        // The composer.lock of the base/main branch has acme/base 0.9.0.
        writeFile($this->root . '/previous/acme/base/m.txt', "level = 1\nkeep\nwidth = 80\n");
        ($this->lock)('0.9.0');
        ($this->git)('init', '-q');
        ($this->git)('add', 'composer.lock');
        ($this->git)('commit', '-q', '-m', 'Base');
        ($this->git)('branch', 'base/main');

        // composer update installed acme/base 1.0.0.
        ($this->lock)('1.0.0');
        $this->updated = function (): Composer {
            $other = new Package('acme/other', '1.0.0.0', '1.0.0');

            return ($this->composer)([
                ($this->package)('acme/base', $this->merge, ['m.txt' => "level = 2\nkeep\nwidth = 80\n"]),
                $other,
                new AliasPackage($other, '1.1.0.0', '1.1.0'),
            ]);
        };
    });

    it('merges the update since the composer.lock of the reference', function () {
        writeFile($this->root . '/m.txt', "level = 1\nkeep\nwidth = 120\n");

        expect(($this->command)(($this->updated)(), ['--from-lock' => 'base/main']))->toBe(0, $this->io->getOutput());
        expect(file_get_contents($this->root . '/m.txt'))->toBe("level = 2\nkeep\nwidth = 120\n");
    });

    it('gives the reference of the run in the conflict hint', function () {
        writeFile($this->root . '/m.txt', "level = 5\nkeep\nwidth = 80\n");

        expect(($this->command)(($this->updated)(), ['--from-lock' => 'base/main']))->toBe(1);
        expect($this->io->getOutput())
            ->toContain(
                'No file was written. To write the conflict markers and resolve them by hand, run composer foehn:scaffold --from-lock=base/main --conflicts.',
            )
            ->not->toContain('HEAD');
        expect(file_get_contents($this->root . '/m.txt'))->toBe("level = 5\nkeep\nwidth = 80\n");

        expect(($this->command)(($this->updated)(), ['--from-lock' => 'base/main', '--conflicts' => true]))->toBe(0);
        expect(file_get_contents($this->root . '/m.txt'))
            ->toContain("<<<<<<< project\nlevel = 5\n")
            ->toContain("=======\nlevel = 2\n>>>>>>> acme/base\n");
    });

    it('gives HEAD in the hint of --from-lock with no reference', function () {
        writeFile($this->root . '/m.txt', "level = 5\nkeep\nwidth = 80\n");

        expect(($this->command)(($this->updated)(), ['--from-lock' => null]))->toBe(1);
        expect($this->io->getOutput())->toContain('run composer foehn:scaffold --from-lock=HEAD --conflicts.');
    });

    it('quotes a reference that the shell would change', function () {
        writeFile($this->root . '/m.txt', "level = 5\nkeep\nwidth = 80\n");

        expect(($this->command)(($this->updated)(), ['--from-lock' => 'HEAD~0']))->toBe(1);
        expect($this->io->getOutput())->toContain("run composer foehn:scaffold --from-lock='HEAD~0' --conflicts.");
    });

    it('gives the reference of the run when the check fails', function () {
        writeFile($this->root . '/m.txt', "level = 1\nkeep\nwidth = 120\n");

        expect(($this->command)(($this->updated)(), ['--from-lock' => 'base/main', '--check' => true]))->toBe(1);
        expect($this->io->getOutput())
            ->toContain(
                'the files above are not in the state that the packages ask for. Run composer foehn:scaffold --from-lock=base/main.',
            );
    });

    it('refuses a project with no composer.lock', function () {
        unlink($this->root . '/composer.lock');

        expect(($this->command)(($this->updated)(), ['--from-lock' => 'base/main']))->toBe(1);
        expect($this->io->getOutput())->toContain('Foehn: --from-lock needs a composer.lock.');
    });

    it('refuses a vendor directory that misses a package of composer.lock', function () {
        $composer = ($this->composer)([
            ($this->package)('acme/base', $this->merge, ['m.txt' => "level = 2\nkeep\nwidth = 80\n"]),
        ]);

        expect(($this->command)($composer, ['--from-lock' => 'base/main']))->toBe(1);
        expect($this->io->getOutput())
            ->toContain('vendor/ has no acme/other, and composer.lock has 1.0.0. Run composer install first.');
    });

    it('refuses a dev install that misses a dev package of composer.lock', function () {
        $composer = ($this->updated)();
        $local = $composer->getRepositoryManager()->getLocalRepository();
        assert($local instanceof InstalledArrayRepository);
        $local->write(true, $composer->getInstallationManager());

        expect(($this->command)($composer, ['--from-lock' => 'base/main']))->toBe(1);
        expect($this->io->getOutput())
            ->toContain('vendor/ has no acme/tools, and composer.lock has 1.0.0. Run composer install first.');
    });

    it('refuses a vendor directory that does not match composer.lock', function () {
        ($this->lock)('1.1.0');

        expect(($this->command)(($this->updated)(), ['--from-lock' => 'base/main']))->toBe(1);
        expect($this->io->getOutput())
            ->toContain('vendor/ has acme/base 1.0.0, and composer.lock has 1.1.0. Run composer install first.');
    });

    it('refuses a reference with no composer.lock', function () {
        expect(($this->command)(($this->updated)(), ['--from-lock' => 'no-such-ref']))->toBe(1);
        expect($this->io->getOutput())->toContain('Cannot read composer.lock at no-such-ref');
    });

    it('refuses a composer.lock that is not JSON', function () {
        writeFile($this->root . '/composer.lock', '{');
        ($this->git)('commit', '-q', '-a', '-m', 'Broken');
        ($this->lock)('1.0.0');

        expect(($this->command)(($this->updated)(), ['--from-lock' => 'HEAD']))->toBe(1);
        expect($this->io->getOutput())->toContain('Cannot read composer.lock at HEAD: Syntax error');
    });
});

describe('Migrations', function () {
    beforeEach(function () {
        $this->migrating = fn(): Composer => ($this->composer)([
            ($this->package)(
                'acme/base',
                ['files' => ['a.txt' => 'a.txt'], 'migrations' => ['1.0.0' => 'migrations/1.0.0.php']],
                [
                    'a.txt' => "base\n",
                    'migrations/1.0.0.php' => <<<'PHP'
                        <?php
                        file_put_contents('migrated.txt', getenv('FOEHN_SCAFFOLD_FROM') . ' to ' . getenv('FOEHN_SCAFFOLD_TO'));
                        PHP,
                ],
            ),
        ]);
    });

    it('runs the migrations of an updated package after the files', function () {
        $previous = new Package('acme/base', '0.9.0.0', '0.9.0');

        expect(new ComposerScaffold(($this->migrating)(), $this->io, $this->root)->run([
            'acme/base' => $previous,
        ]))->toBeTrue();

        expect(file_get_contents($this->root . '/migrated.txt'))->toBe('0.9.0 to 1.0.0');
        expect($this->io->getOutput())->toContain('Migration: acme/base 1.0.0 (php)');
    });

    it('does not run the migrations of a development version', function () {
        $previous = new Package('acme/base', 'dev-main', 'dev-main');

        new ComposerScaffold(($this->migrating)(), $this->io, $this->root)->run(['acme/base' => $previous]);

        expect(file_exists($this->root . '/migrated.txt'))->toBeFalse();
        expect($this->io->getOutput())
            ->toContain('Foehn: the migrations of acme/base did not run: dev-main or 1.0.0 is a development version.');
    });

    it('does not run the migrations when the files have conflicts, and gives the command to run again', function () {
        $previous = new Package('acme/base', '0.9.0.0', '0.9.0');
        writeFile($this->root . '/a.txt', "<<<<<<< project\nmine\n=======\ntheirs\n>>>>>>> acme/base\n");
        $composer = ($this->composer)([
            ($this->package)(
                'acme/base',
                [
                    'files' => ['a.txt' => ['source' => 'a.txt', 'mode' => 'merge']],
                    'migrations' => ['1.0.0' => 'migrations/1.0.0.php'],
                ],
                ['a.txt' => "base\n", 'migrations/1.0.0.php' => "<?php\ntouch('migrated.txt');\n"],
            ),
        ]);

        new ComposerScaffold($composer, $this->io, $this->root)->run(
            ['acme/base' => $previous],
            withConflicts: true,
            command: 'composer foehn:scaffold --from-lock=base/main',
        );

        expect(file_exists($this->root . '/migrated.txt'))->toBeFalse();
        expect($this->io->getOutput())
            ->toContain(
                'Foehn: the migrations did not run, because the files have conflicts. Resolve them, and run composer foehn:scaffold --from-lock=base/main.',
            );
    });

    it('does not tell to run the migrations again when nothing was updated', function () {
        writeFile($this->root . '/a.txt', "<<<<<<< project\nmine\n=======\ntheirs\n>>>>>>> acme/base\n");
        $composer = ($this->composer)([
            ($this->package)(
                'acme/base',
                ['files' => ['a.txt' => ['source' => 'a.txt', 'mode' => 'merge']]],
                [
                    'a.txt' => "base\n",
                ],
            ),
        ]);

        new ComposerScaffold($composer, $this->io, $this->root)->run(
            withConflicts: true,
            command: 'composer foehn:scaffold',
        );

        expect($this->io->getOutput())->not->toContain('the migrations did not run');
    });
});
