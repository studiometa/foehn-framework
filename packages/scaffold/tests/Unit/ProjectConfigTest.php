<?php

declare(strict_types=1);

use Studiometa\FoehnScaffold\Mode;
use Studiometa\FoehnScaffold\ProjectConfig;
use Studiometa\FoehnScaffold\ScaffoldException;
use Studiometa\FoehnScaffold\ScaffoldFile;

describe('ProjectConfig::fromExtra', function () {
    it('changes nothing without a configuration', function () {
        $config = ProjectConfig::fromExtra([]);
        $file = new ScaffoldFile('a.txt', 'a.txt', Mode::Managed, 'acme/base');

        expect($config->isExcluded('a.txt'))->toBeFalse();
        expect($config->modeOf($file))->toBe(Mode::Managed);
    });

    it('opts a file out with false', function () {
        $config = ProjectConfig::fromExtra(['foehn-scaffold' => ['files' => ['./.gitlab-ci.yml' => false]]]);

        expect($config->isExcluded('.gitlab-ci.yml'))->toBeTrue();
        expect($config->isExcluded('other.yml'))->toBeFalse();
    });

    it('replaces the mode of a file', function () {
        $config = ProjectConfig::fromExtra(['foehn-scaffold' => ['files' => ['mago.toml' => ['mode' => 'seed']]]]);

        expect($config->modeOf(new ScaffoldFile('mago.toml', 'mago.toml', Mode::Merge, 'acme/base')))->toBe(Mode::Seed);
        expect($config->modeOf(new ScaffoldFile('other.toml', 'other.toml', Mode::Merge, 'acme/base')))
            ->toBe(Mode::Merge);
    });

    it('refuses another value', function (mixed $value) {
        ProjectConfig::fromExtra(['foehn-scaffold' => ['files' => ['a.txt' => $value]]]);
    })->with([true, 'seed', [['mode' => 'copy']], [[]]])->throws(
        ScaffoldException::class,
        'must be false or { "mode": "managed|seed|merge" }',
    );

    it('allows only the studiometa/foehn-* packages with no configuration', function () {
        $config = ProjectConfig::fromExtra([]);

        expect($config->isAllowed('studiometa/foehn-base'))->toBeTrue();
        expect($config->isAllowed('studiometa/foehn-base-dev'))->toBeTrue();
        expect($config->isAllowed('studiometa/other'))->toBeFalse();
        expect($config->isAllowed('acme/foehn-base'))->toBeFalse();
    });

    it('allows the packages of allowed-packages, by name or with a wildcard', function () {
        $config = ProjectConfig::fromExtra([
            'foehn-scaffold' => [
                'allowed-packages' => ['acme/wordpress-layer', 'acme/tools-*'],
            ],
        ]);

        expect($config->isAllowed('acme/wordpress-layer'))->toBeTrue();
        expect($config->isAllowed('acme/wordpress-layer-dev'))->toBeFalse();
        expect($config->isAllowed('acme/tools-ci'))->toBeTrue();
        expect($config->isAllowed('acme/other'))->toBeFalse();
        expect($config->isAllowed('studiometa/foehn-base'))->toBeTrue();
    });

    it('refuses allowed-packages that is not a list of names', function (mixed $value) {
        ProjectConfig::fromExtra(['foehn-scaffold' => ['allowed-packages' => $value]]);
    })->with(['acme/*', [['acme/a' => true]], [[1]]])->throws(
        ScaffoldException::class,
        'extra.foehn-scaffold.allowed-packages must be a list of package names',
    );

    it('refuses files that are not an object', function () {
        ProjectConfig::fromExtra(['foehn-scaffold' => ['files' => 'a.txt']]);
    })->throws(ScaffoldException::class, 'extra.foehn-scaffold.files must be an object');
});
