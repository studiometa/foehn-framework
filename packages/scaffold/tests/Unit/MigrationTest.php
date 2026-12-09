<?php

declare(strict_types=1);

use Composer\IO\BufferIO;
use Studiometa\FoehnScaffold\Migration;
use Studiometa\FoehnScaffold\MigrationRunner;
use Studiometa\FoehnScaffold\MigrationType;
use Studiometa\FoehnScaffold\PackageScaffold;
use Studiometa\FoehnScaffold\ScaffoldException;

describe('Migration::fromDeclaration', function () {
    it('reads a string as a PHP script', function () {
        $migration = Migration::fromDeclaration('acme/base', '1.2.0', './migrations/1.2.0.php');

        expect($migration->type)->toBe(MigrationType::Php);
        expect($migration->path)->toBe('migrations/1.2.0.php');
        expect($migration->normalizedVersion)->toBe('1.2.0.0');
    });

    it('reads a Rector configuration', function () {
        $migration = Migration::fromDeclaration('acme/base', 'v2.0', ['rector' => 'rector/2.0.php']);

        expect($migration->type)->toBe(MigrationType::Rector);
        expect($migration->normalizedVersion)->toBe('2.0.0.0');
    });

    it('refuses a version that is not a version', function () {
        Migration::fromDeclaration('acme/base', 'next', 'next.php');
    })->throws(ScaffoldException::class, 'acme/base: the migration version "next" is not a version.');

    it('refuses a declaration with no type or with two types', function (mixed $declaration) {
        Migration::fromDeclaration('acme/base', '1.0.0', $declaration);
    })->with([[['shell' => 'a.sh']], [['php' => 'a.php', 'rector' => 'b.php']], [['php' => true]], [42]])->throws(
        ScaffoldException::class,
        'must be a path, or an object with one "php" or "rector" path',
    );

    it('refuses a path outside the package', function () {
        Migration::fromDeclaration('acme/base', '1.0.0', '../a.php');
    })->throws(ScaffoldException::class, 'must be relative and stay in its root');
});

describe('PackageScaffold migrations', function () {
    beforeEach(function () {
        $this->scaffold = PackageScaffold::fromExtra('acme/base', [
            'foehn-scaffold' => [
                'migrations' => [
                    '1.10.0' => 'm/1.10.0.php',
                    '1.2.0' => 'm/1.2.0.php',
                    '1.9.0' => ['rector' => 'm/1.9.0.php'],
                    '2.0.0' => 'm/2.0.0.php',
                ],
            ],
        ]);
    });

    it('sorts the migrations by version', function () {
        expect(array_map(
            static fn(Migration $migration): string => $migration->version,
            $this->scaffold->migrations,
        ))->toBe(['1.2.0', '1.9.0', '1.10.0', '2.0.0']);
        expect($this->scaffold->isEmpty())->toBeFalse();
    });

    it('selects the migrations after the previous version and up to the new one', function (
        string $from,
        string $to,
        array $expected,
    ) {
        $migrations = $this->scaffold->migrationsBetween($from, $to);

        expect(array_map(static fn(Migration $migration): string => $migration->version, $migrations))->toBe($expected);
    })->with([
        'one minor' => ['1.2.0.0', '1.9.0.0', ['1.9.0']],
        'many' => ['1.0.0.0', '2.0.0.0', ['1.2.0', '1.9.0', '1.10.0', '2.0.0']],
        'patch between' => ['1.9.5.0', '1.10.1.0', ['1.10.0']],
        'same version' => ['1.9.0.0', '1.9.0.0', []],
        'downgrade' => ['2.0.0.0', '1.0.0.0', []],
        'a prerelease of the version' => ['1.9.0.0', '2.0.0.0-beta1', ['1.10.0']],
    ]);

    it('refuses migrations that are not an object', function () {
        PackageScaffold::fromExtra('acme/base', ['foehn-scaffold' => ['migrations' => 'm.php']]);
    })->throws(ScaffoldException::class, 'extra.foehn-scaffold.migrations must be an object');
});

describe('MigrationRunner', function () {
    beforeEach(function () {
        $this->root = scaffoldDirectory();
        $this->package = scaffoldDirectory('package');
        $this->io = new BufferIO();
        $this->runner = new MigrationRunner($this->io, $this->root, $this->root . '/vendor/bin');
    });

    afterEach(function () {
        removeDirectory($this->root);
        removeDirectory($this->package);
    });

    it('runs a PHP script in the project root, with the versions of the update', function () {
        writeFile(
            $this->package . '/m.php',
            '<?php file_put_contents("migrated.txt", getenv("FOEHN_SCAFFOLD_PACKAGE") . " " . getenv("FOEHN_SCAFFOLD_VERSION") . " " . getenv("FOEHN_SCAFFOLD_FROM") . " " . getenv("FOEHN_SCAFFOLD_TO")); echo "done\n";',
        );

        $this->runner->run(Migration::fromDeclaration('acme/base', '1.2.0', 'm.php'), $this->package, '1.1.0', '1.3.0');

        expect(file_get_contents($this->root . '/migrated.txt'))->toBe('acme/base 1.2.0 1.1.0 1.3.0');
        expect($this->io->getOutput())->toContain('Migration: acme/base 1.2.0 (php)')->toContain('done');
    });

    it('fails when the script fails', function () {
        writeFile($this->package . '/m.php', '<?php exit(3);');

        $this->runner->run(Migration::fromDeclaration('acme/base', '1.2.0', 'm.php'), $this->package, '1.1.0', '1.2.0');
    })->throws(ScaffoldException::class, 'acme/base: the migration 1.2.0 failed with the exit code 3.');

    it('fails when the script does not exist', function () {
        $this->runner->run(Migration::fromDeclaration('acme/base', '1.2.0', 'm.php'), $this->package, '1.1.0', '1.2.0');
    })->throws(ScaffoldException::class, 'acme/base: the migration 1.2.0 "m.php" does not exist.');

    it('runs Rector process with the configuration of the package', function () {
        writeFile($this->package . '/rector.php', '<?php');
        writeFile(
            $this->root . '/vendor/bin/rector',
            '<?php file_put_contents("rector.txt", implode(" ", array_slice($argv, 1)));',
        );

        $this->runner->run(Migration::fromDeclaration('acme/base', '1.2.0', [
            'rector' => 'rector.php',
        ]), $this->package, '1.1.0', '1.2.0');

        expect(file_get_contents($this->root . '/rector.txt'))
            ->toBe('process --config=' . $this->package . '/rector.php --no-progress-bar --no-diffs');
    });

    it('needs Rector for a Rector migration', function () {
        writeFile($this->package . '/rector.php', '<?php');

        $this->runner->run(Migration::fromDeclaration('acme/base', '1.2.0', [
            'rector' => 'rector.php',
        ]), $this->package, '1.1.0', '1.2.0');
    })->throws(ScaffoldException::class, 'needs Rector. Run composer require --dev rector/rector.');
});
