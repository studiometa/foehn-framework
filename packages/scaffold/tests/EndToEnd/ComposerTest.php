<?php

declare(strict_types=1);

/**
 * The plugin in a real Composer run.
 *
 * Each test builds a project with packages from path repositories, one per
 * version, and runs the Composer of the monorepo with its own home and cache. No
 * network: Packagist is off.
 */

/**
 * Write a version of a fixture package.
 *
 * @param array<string, mixed>  $composer The composer.json, without the name and the version.
 * @param array<string, string> $files    The files of the package, by path.
 */
function fixturePackage(string $root, string $name, string $version, array $composer, array $files = []): array
{
    $directory = $root . '/packages/' . str_replace('/', '-', $name) . '-' . $version;

    writeFile($directory . '/composer.json', json_encode(['name' => $name, ...$composer], JSON_PRETTY_PRINT));

    foreach ($files as $path => $contents) {
        writeFile($directory . '/' . $path, $contents);
    }

    return [
        'type' => 'path',
        'url' => $directory,
        'canonical' => false,
        'options' => ['symlink' => false, 'versions' => [$name => $version]],
    ];
}

/**
 * Run a command in the project, with a home of its own: no global Composer or Git
 * configuration of the machine applies.
 *
 * @return array{int, string}
 */
function runIn(string $project, string $command): array
{
    $home = dirname($project) . '/home';
    $environment = [
        'COMPOSER_HOME' => $home,
        'COMPOSER_CACHE_DIR' => $home . '/cache',
        'COMPOSER_NO_INTERACTION' => '1',
        'COMPOSER_NO_AUDIT' => '1',
        'COMPOSER_ALLOW_SUPERUSER' => '1',
        'GIT_CONFIG_NOSYSTEM' => '1',
        'GIT_AUTHOR_NAME' => 'Acme',
        'GIT_AUTHOR_EMAIL' => 'dev@acme.test',
        'GIT_COMMITTER_NAME' => 'Acme',
        'GIT_COMMITTER_EMAIL' => 'dev@acme.test',
        'PATH' => (string) getenv('PATH'),
        'HOME' => $home,
    ];

    $pipes = [];
    $process = proc_open($command . ' 2>&1', [1 => ['pipe', 'w']], $pipes, $project, $environment);
    $output = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);

    return [proc_close($process), $output];
}

/**
 * Run the Composer of the monorepo in the project.
 *
 * @return array{int, string}
 */
function composerIn(string $project, string $arguments): array
{
    $composer = dirname(__DIR__, 4) . '/vendor/bin/composer';

    return runIn($project, PHP_BINARY . ' ' . escapeshellarg($composer) . ' ' . $arguments);
}

/**
 * Commit all the files of the project, in a new repository on the first call.
 */
function commitProject(string $project): void
{
    if (!is_dir($project . '/.git')) {
        file_put_contents($project . '/.gitignore', "/vendor/\n");
        runIn($project, 'git init -q');
    }

    [$code, $output] = runIn($project, 'git add -A && git commit -q -m commit');

    expect($code)->toBe(0, $output);
}

beforeEach(function () {
    $this->root = scaffoldDirectory('composer');
    $this->project = $this->root . '/project';
    mkdir($this->project);

    $requireScaffold = ['require' => ['studiometa/foehn-scaffold' => '*']];

    // Each version keeps the migrations of the versions before it. A migration
    // appends a line to migrated.txt, so a test sees how many times it ran.
    $migration = '<?php file_put_contents("migrated.txt", getenv("FOEHN_SCAFFOLD_VERSION") . ": " . getenv("FOEHN_SCAFFOLD_FROM") . " -> " . getenv("FOEHN_SCAFFOLD_TO") . "\n", FILE_APPEND);';
    $migrations = [
        '1.0.0' => ['1.0.0' => 'migrations/1.0.0.php'],
        '1.1.0' => ['1.0.0' => 'migrations/1.0.0.php', '1.1.0' => 'migrations/1.1.0.php'],
    ];

    $base = fn(string $version, string $mago, string $nginx): array => fixturePackage(
        $this->root,
        'acme/base',
        $version,
        [
            ...$requireScaffold,
            'extra' => [
                'foehn-scaffold' => [
                    'files' => [
                        'nginx.conf' => 'scaffold/nginx.conf',
                        'mago.toml' => ['source' => 'scaffold/mago.toml', 'mode' => 'merge'],
                        '.env.example' => ['source' => 'scaffold/.env.example', 'mode' => 'seed'],
                        'ci.yml' => 'scaffold/ci.yml',
                    ],
                    'migrations' => $migrations[$version],
                ],
            ],
        ],
        [
            'scaffold/nginx.conf' => $nginx,
            'scaffold/mago.toml' => $mago,
            'scaffold/.env.example' => "APP_ENV=local\n",
            'scaffold/ci.yml' => "base: ci\n",
            'migrations/1.0.0.php' => $migration,
            'migrations/1.1.0.php' => $migration,
        ],
    );

    $repositories = [
        [
            'type' => 'path',
            'url' => dirname(__DIR__, 2),
            'options' => ['symlink' => true, 'versions' => ['studiometa/foehn-scaffold' => '1.0.0']],
        ],
        $base('1.0.0', "[linter]\nlevel = 1\n\n[formatter]\nwidth = 80\n", "base nginx 1.0.0\n"),
        $base('1.1.0', "[linter]\nlevel = 2\n\n[formatter]\nwidth = 80\n", "base nginx 1.1.0\n"),
        fixturePackage(
            $this->root,
            'acme/layer',
            '1.0.0',
            [
                'require' => ['acme/base' => '^1.0'],
                'extra' => ['foehn-scaffold' => ['files' => ['nginx.conf' => 'layer/nginx.conf']]],
            ],
            ['layer/nginx.conf' => "layer nginx\n"],
        ),
        fixturePackage(
            $this->root,
            'acme/layer-dev',
            '1.0.0',
            [
                'require' => ['acme/layer' => '^1.0'],
                'extra' => ['foehn-scaffold' => ['files' => ['ci.yml' => 'dev/ci.yml']]],
            ],
            ['dev/ci.yml' => "dev: ci\n"],
        ),
        ['packagist.org' => false],
    ];

    /**
     * Write the composer.json of the project.
     *
     * @param array<string, mixed> $extra The project allows the `acme/*` packages, unless it sets `allowed-packages`.
     */
    $this->writeProject = function (string $baseVersion, array $extra = []) use ($repositories): void {
        $extra['foehn-scaffold']['allowed-packages'] ??= ['acme/*'];

        file_put_contents($this->project . '/composer.json', json_encode([
            'name' => 'acme/project',
            'version' => '1.0.0',
            'repositories' => $repositories,
            'require' => ['acme/layer' => '1.0.0', 'acme/base' => $baseVersion],
            'require-dev' => ['acme/layer-dev' => '1.0.0'],
            'config' => ['allow-plugins' => ['studiometa/foehn-scaffold' => true]],
            'extra' => $extra,
        ], JSON_PRETTY_PRINT));
    };

    $this->read = fn(string $path): string => (string) file_get_contents($this->project . '/' . $path);
});

afterEach(function () {
    removeDirectory($this->root);
});

it('writes the files of the layers on install', function () {
    ($this->writeProject)('1.0.0');
    writeFile($this->project . '/config/scaffold/nginx.conf.append', "project nginx\n");

    [$code, $output] = composerIn($this->project, 'install');

    expect($code)->toBe(0, $output);
    expect($output)->toContain('Foehn: Writing the scaffold files...');
    // The layer replaces the file of the base, and the project adds to it.
    expect(($this->read)('nginx.conf'))->toBe("layer nginx\nproject nginx\n");
    expect(($this->read)('mago.toml'))->toBe("[linter]\nlevel = 1\n\n[formatter]\nwidth = 80\n");
    expect(($this->read)('.env.example'))->toBe("APP_ENV=local\n");
    expect(($this->read)('ci.yml'))->toBe("dev: ci\n");

    [$code, $output] = composerIn($this->project, 'foehn:scaffold --check');

    expect($code)->toBe(0, $output);
});

it('merges the change of a package into the change of the project on update', function () {
    ($this->writeProject)('1.0.0');
    expect(composerIn($this->project, 'install')[0])->toBe(0);
    file_put_contents($this->project . '/mago.toml', "[linter]\nlevel = 1\n\n[formatter]\nwidth = 120\n");
    file_put_contents($this->project . '/.env.example', "APP_ENV=production\n");

    ($this->writeProject)('1.1.0');
    [$code, $output] = composerIn($this->project, 'update acme/base');

    expect($code)->toBe(0, $output);
    expect($output)->toContain('Merged: mago.toml (acme/base, merge)');
    expect(($this->read)('mago.toml'))->toBe("[linter]\nlevel = 2\n\n[formatter]\nwidth = 120\n");
    expect(($this->read)('.env.example'))->toBe("APP_ENV=production\n");
});

it('fails the update on a conflict and writes nothing', function () {
    ($this->writeProject)('1.0.0');
    expect(composerIn($this->project, 'install')[0])->toBe(0);
    file_put_contents($this->project . '/mago.toml', "[linter]\nlevel = 5\n\n[formatter]\nwidth = 80\n");
    file_put_contents($this->project . '/nginx.conf', "changed\n");

    ($this->writeProject)('1.1.0');
    [$code, $output] = composerIn($this->project, 'update acme/base');

    expect($code)->not->toBe(0);
    expect($output)->toContain('The scaffold has a conflict in mago.toml. No file was written.');
    // vendor/ has the new versions: only --from-lock with the composer.lock of before the update merges again.
    expect($output)->toContain('--from-lock=<ref>');
    expect(($this->read)('mago.toml'))->toBe("[linter]\nlevel = 5\n\n[formatter]\nwidth = 80\n");
    expect(($this->read)('nginx.conf'))->toBe("changed\n");
});

it('fails the check when a managed file changed', function () {
    ($this->writeProject)('1.0.0');
    expect(composerIn($this->project, 'install')[0])->toBe(0);
    file_put_contents($this->project . '/nginx.conf', "changed\n");
    unlink($this->project . '/.env.example');

    [$code, $output] = composerIn($this->project, 'foehn:scaffold --check');

    expect($code)->toBe(1);
    expect($output)->toContain('Updated: nginx.conf (acme/layer, managed)');
    expect($output)->not->toContain('.env.example');
    expect(($this->read)('nginx.conf'))->toBe("changed\n");

    expect(composerIn($this->project, 'foehn:scaffold')[0])->toBe(0);
    expect(($this->read)('nginx.conf'))->toBe("layer nginx\n");
});

it('follows the opt-out and the modes of the project', function () {
    ($this->writeProject)('1.0.0', [
        'foehn-scaffold' => ['files' => ['ci.yml' => false, 'nginx.conf' => ['mode' => 'seed']]],
    ]);
    writeFile($this->project . '/nginx.conf', "project nginx\n");

    [$code, $output] = composerIn($this->project, 'install');

    expect($code)->toBe(0, $output);
    expect(file_exists($this->project . '/ci.yml'))->toBeFalse();
    expect(($this->read)('nginx.conf'))->toBe("project nginx\n");
});

it('keeps the file of a dev package on an install without dev packages', function () {
    ($this->writeProject)('1.0.0');
    expect(composerIn($this->project, 'install')[0])->toBe(0);

    [$code, $output] = composerIn($this->project, 'install --no-dev');

    expect($code)->toBe(0, $output);
    expect(($this->read)('ci.yml'))->toBe("dev: ci\n");
});

it('writes nothing for a package that the project does not allow', function () {
    ($this->writeProject)('1.0.0', ['foehn-scaffold' => ['allowed-packages' => []]]);

    [$code, $output] = composerIn($this->project, 'install');

    expect($code)->toBe(0, $output);
    expect($output)
        ->toContain('Foehn: acme/base declares extra.foehn-scaffold, but the project does not allow it.')
        ->toContain('add "acme/layer-dev" to extra.foehn-scaffold.allowed-packages');
    expect(glob($this->project . '/{nginx.conf,mago.toml,.env.example,ci.yml}', GLOB_BRACE))->toBe([]);

    [$code, $output] = composerIn($this->project, 'foehn:scaffold --check');

    expect($code)->toBe(0, $output);
    expect($output)->toContain('Foehn: acme/layer declares extra.foehn-scaffold');

    ($this->writeProject)('1.0.0', [
        'foehn-scaffold' => [
            'allowed-packages' => ['acme/base', 'acme/layer', 'acme/layer-dev'],
        ],
    ]);

    [$code, $output] = composerIn($this->project, 'foehn:scaffold');

    expect($code)->toBe(0, $output);
    expect($output)->not->toContain('does not allow');
    expect(($this->read)('nginx.conf'))->toBe("layer nginx\n");
    expect(($this->read)('ci.yml'))->toBe("dev: ci\n");
});

describe('--from-lock', function () {
    beforeEach(function () {
        ($this->writeProject)('1.0.0');
        expect(composerIn($this->project, 'install')[0])->toBe(0);
        commitProject($this->project);
        ($this->writeProject)('1.1.0');
    });

    it('applies the update that Composer made with --no-plugins', function () {
        file_put_contents($this->project . '/mago.toml', "[linter]\nlevel = 1\n\n[formatter]\nwidth = 120\n");
        [$code, $output] = composerIn($this->project, 'update acme/base --no-plugins');
        expect($code)->toBe(0, $output);
        expect($output)->not->toContain('Foehn');
        expect(($this->read)('nginx.conf'))->toBe("layer nginx\n");

        [$code, $output] = composerIn($this->project, 'foehn:scaffold --from-lock');

        expect($code)->toBe(0, $output);
        expect($output)->toContain('Merged: mago.toml (acme/base, merge)');
        expect(($this->read)('mago.toml'))->toBe("[linter]\nlevel = 2\n\n[formatter]\nwidth = 120\n");

        // Once applied, the same comparison changes nothing.
        [$code, $output] = composerIn($this->project, 'foehn:scaffold --from-lock=HEAD --check');

        expect($code)->toBe(0, $output);
    });

    it('fails on a conflict, and writes the markers on demand', function () {
        file_put_contents($this->project . '/mago.toml', "[linter]\nlevel = 5\n\n[formatter]\nwidth = 80\n");
        expect(composerIn($this->project, 'update acme/base --no-plugins')[0])->toBe(0);

        [$code, $output] = composerIn($this->project, 'foehn:scaffold --from-lock=HEAD');

        expect($code)->toBe(1);
        expect($output)->toContain('run composer foehn:scaffold --from-lock=HEAD --conflicts');
        expect(($this->read)('mago.toml'))->toBe("[linter]\nlevel = 5\n\n[formatter]\nwidth = 80\n");

        [$code, $output] = composerIn($this->project, 'foehn:scaffold --from-lock=HEAD --conflicts');

        expect($code)->toBe(0, $output);
        expect(($this->read)('mago.toml'))
            ->toContain("<<<<<<< project\nlevel = 5\n=======\nlevel = 2\n>>>>>>> acme/base\n");

        // An unresolved conflict fails each run, the check included.
        expect(composerIn($this->project, 'foehn:scaffold --check')[0])->toBe(1);
    });

    it('refuses a vendor directory that does not match composer.lock', function () {
        expect(composerIn($this->project, 'update acme/base --no-plugins --no-install')[0])->toBe(0);

        [$code, $output] = composerIn($this->project, 'foehn:scaffold --from-lock');

        expect($code)->toBe(1);
        expect($output)->toContain(
            'vendor/ has acme/base 1.0.0, and composer.lock has 1.1.0. Run composer install first.',
        );
    });

    it('refuses a reference with no composer.lock', function () {
        [$code, $output] = composerIn($this->project, 'foehn:scaffold --from-lock=no-such-ref');

        expect($code)->toBe(1);
        expect($output)->toContain('Cannot read composer.lock at no-such-ref');
    });
});

describe('migrations', function () {
    beforeEach(function () {
        ($this->writeProject)('1.0.0');
        expect(composerIn($this->project, 'install')[0])->toBe(0);
        ($this->writeProject)('1.1.0');
    });

    it('runs no migration on a first install', function () {
        expect(file_exists($this->project . '/migrated.txt'))->toBeFalse();
    });

    it('runs the migrations of the new versions once, on update', function () {
        [$code, $output] = composerIn($this->project, 'update acme/base');

        expect($code)->toBe(0, $output);
        expect($output)->toContain('Migration: acme/base 1.1.0 (php)');
        expect(($this->read)('migrated.txt'))->toBe("1.1.0: 1.0.0 -> 1.1.0\n");

        expect(composerIn($this->project, 'foehn:scaffold')[0])->toBe(0);
        expect(composerIn($this->project, 'install')[0])->toBe(0);
        expect(($this->read)('migrated.txt'))->toBe("1.1.0: 1.0.0 -> 1.1.0\n");
    });

    it('runs the migrations of the update with --from-lock, and not after the commit', function () {
        ($this->writeProject)('1.0.0');
        commitProject($this->project);
        ($this->writeProject)('1.1.0');
        expect(composerIn($this->project, 'update acme/base --no-plugins')[0])->toBe(0);

        [$code, $output] = composerIn($this->project, 'foehn:scaffold --from-lock=HEAD');

        expect($code)->toBe(0, $output);
        expect(($this->read)('migrated.txt'))->toBe("1.1.0: 1.0.0 -> 1.1.0\n");

        commitProject($this->project);
        expect(composerIn($this->project, 'foehn:scaffold --from-lock=HEAD')[0])->toBe(0);
        expect(($this->read)('migrated.txt'))->toBe("1.1.0: 1.0.0 -> 1.1.0\n");
    });

    it('runs no migration of a package that the project does not allow', function () {
        ($this->writeProject)('1.1.0', ['foehn-scaffold' => ['allowed-packages' => ['acme/layer', 'acme/layer-dev']]]);

        [$code, $output] = composerIn($this->project, 'update acme/base');

        expect($code)->toBe(0, $output);
        expect($output)->toContain('Foehn: acme/base declares extra.foehn-scaffold, but the project does not allow it.');
        expect(file_exists($this->project . '/migrated.txt'))->toBeFalse();
    });

    it('runs no migration in a check', function () {
        expect(composerIn($this->project, 'update acme/base --no-plugins')[0])->toBe(0);

        composerIn($this->project, 'foehn:scaffold --check');

        expect(file_exists($this->project . '/migrated.txt'))->toBeFalse();
    });
});
