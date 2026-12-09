<?php

declare(strict_types=1);

use Studiometa\FoehnScaffold\Layers;
use Studiometa\FoehnScaffold\PackageScaffold;
use Studiometa\FoehnScaffold\ScaffoldException;

/**
 * @param array<string, string> $files
 */
function layer(string $package, array $files): PackageScaffold
{
    return PackageScaffold::fromExtra($package, ['foehn-scaffold' => ['files' => $files]]);
}

describe('Layers::resolve', function () {
    it('keeps the files that one package ships', function () {
        $layers = Layers::resolve([layer('acme/base', ['b.txt' => 'b.txt', 'a.txt' => 'a.txt'])], []);

        expect(array_keys($layers->files))->toBe(['a.txt', 'b.txt']);
        expect($layers->order)->toBe(['acme/base']);
    });

    it('gives a file to the package that requires the other', function () {
        $layers = Layers::resolve([
            layer('acme/layer', ['nginx.conf' => 'layer/nginx.conf']),
            layer('acme/base', ['nginx.conf' => 'base/nginx.conf', 'base.txt' => 'base.txt']),
        ], ['acme/layer' => ['acme/base']]);

        expect($layers->files['nginx.conf']->package)->toBe('acme/layer');
        expect($layers->files['base.txt']->package)->toBe('acme/base');
        expect($layers->order)->toBe(['acme/base', 'acme/layer']);
    });

    it('follows the requirements through packages that ship no file', function () {
        $layers = Layers::resolve([
            layer('acme/base', ['a.txt' => 'base.txt']),
            layer('acme/top', ['a.txt' => 'top.txt']),
        ], [
            'acme/top' => ['acme/middle'],
            'acme/middle' => ['ACME/Base'],
        ]);

        expect($layers->files['a.txt']->package)->toBe('acme/top');
        expect($layers->order)->toBe(['acme/base', 'acme/top']);
    });

    it('orders three layers from the lowest', function () {
        $layers = Layers::resolve([
            layer('acme/a-top', ['x' => 'x']),
            layer('acme/z-base', ['x' => 'x']),
            layer('acme/m-middle', ['x' => 'x']),
        ], [
            'acme/a-top' => ['acme/m-middle'],
            'acme/m-middle' => ['acme/z-base'],
        ]);

        expect($layers->order)->toBe(['acme/z-base', 'acme/m-middle', 'acme/a-top']);
        expect($layers->files['x']->package)->toBe('acme/a-top');
    });

    it('refuses the same file from two packages with no order', function () {
        Layers::resolve([layer('acme/one', ['a.txt' => 'a.txt']), layer('acme/two', ['a.txt' => 'a.txt'])], []);
    })->throws(
        ScaffoldException::class,
        'acme/one, acme/two ship "a.txt", and no package among them requires all the others',
    );

    it('does not loop on a cycle', function () {
        $layers = Layers::resolve([layer('acme/one', ['a.txt' => 'a.txt']), layer('acme/two', ['b.txt' => 'b.txt'])], [
            'acme/one' => ['acme/two'],
            'acme/two' => ['acme/one'],
        ]);

        expect(array_keys($layers->files))->toBe(['a.txt', 'b.txt']);
        expect($layers->order)->toHaveCount(2);
    });
});
