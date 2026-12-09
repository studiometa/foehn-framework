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

    it('refuses files that are not an object', function () {
        ProjectConfig::fromExtra(['foehn-scaffold' => ['files' => 'a.txt']]);
    })->throws(ScaffoldException::class, 'extra.foehn-scaffold.files must be an object');
});
