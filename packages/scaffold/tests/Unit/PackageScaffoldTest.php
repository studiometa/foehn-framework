<?php

declare(strict_types=1);

use Studiometa\FoehnScaffold\Mode;
use Studiometa\FoehnScaffold\PackageScaffold;
use Studiometa\FoehnScaffold\ScaffoldException;
use Studiometa\FoehnScaffold\ScaffoldFile;

describe('PackageScaffold::fromExtra', function () {
    it('ships no file without a declaration', function () {
        expect(PackageScaffold::fromExtra('acme/base', [])->isEmpty())->toBeTrue();
    });

    it('reads a string as the source of a managed file', function () {
        $scaffold = PackageScaffold::fromExtra('acme/base', [
            'foehn-scaffold' => ['files' => ['nginx/foehn.conf' => 'scaffold/foehn.conf']],
        ]);

        expect($scaffold->files)->toEqual([
            'nginx/foehn.conf' => new ScaffoldFile(
                'nginx/foehn.conf',
                'scaffold/foehn.conf',
                Mode::Managed,
                'acme/base',
            ),
        ]);
    });

    it('reads the source and the mode of an object', function () {
        $scaffold = PackageScaffold::fromExtra('acme/base', [
            'foehn-scaffold' => [
                'files' => [
                    'mago.toml' => ['source' => 'scaffold/mago.toml', 'mode' => 'merge'],
                    '.env.example' => ['source' => 'scaffold/.env.example', 'mode' => 'seed'],
                ],
            ],
        ]);

        expect($scaffold->files['mago.toml']->mode)->toBe(Mode::Merge);
        expect($scaffold->files['.env.example']->mode)->toBe(Mode::Seed);
        expect($scaffold->files['.env.example']->source)->toBe('scaffold/.env.example');
    });

    it('normalizes the paths', function () {
        $scaffold = PackageScaffold::fromExtra('acme/base', [
            'foehn-scaffold' => ['files' => ['./config//app.php' => './scaffold/app.php']],
        ]);

        expect(array_keys($scaffold->files))->toBe(['config/app.php']);
        expect($scaffold->files['config/app.php']->source)->toBe('scaffold/app.php');
    });

    it('refuses an unknown mode', function () {
        PackageScaffold::fromExtra('acme/base', [
            'foehn-scaffold' => ['files' => ['a.txt' => ['source' => 'a.txt', 'mode' => 'overwrite']]],
        ]);
    })->throws(ScaffoldException::class, 'acme/base: the mode of "a.txt" must be "managed", "seed" or "merge".');

    it('refuses a file with no source', function () {
        PackageScaffold::fromExtra('acme/base', [
            'foehn-scaffold' => ['files' => ['a.txt' => ['mode' => 'seed']]],
        ]);
    })->throws(ScaffoldException::class, 'needs a "source" path');

    it('refuses a declaration that is not an object', function () {
        PackageScaffold::fromExtra('acme/base', ['foehn-scaffold' => 'files']);
    })->throws(ScaffoldException::class, 'extra.foehn-scaffold must be an object');

    it('refuses files that are not an object', function () {
        PackageScaffold::fromExtra('acme/base', ['foehn-scaffold' => ['files' => 'a.txt']]);
    })->throws(ScaffoldException::class, 'extra.foehn-scaffold.files must be an object');

    it('refuses a destination outside the project', function (string $destination) {
        PackageScaffold::fromExtra('acme/base', [
            'foehn-scaffold' => ['files' => [$destination => 'a.txt']],
        ]);
    })->with(['../.bashrc', '/etc/hosts', 'C:/Windows/win.ini', 'config/../../a', '', './'])->throws(
        ScaffoldException::class,
        'must be relative and stay in its root',
    );

    it('refuses a source outside the package', function () {
        PackageScaffold::fromExtra('acme/base', [
            'foehn-scaffold' => ['files' => ['a.txt' => '../other/a.txt']],
        ]);
    })->throws(ScaffoldException::class, 'must be relative and stay in its root');
});
