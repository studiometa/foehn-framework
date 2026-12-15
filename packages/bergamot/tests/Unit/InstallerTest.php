<?php

declare(strict_types=1);

use Composer\IO\BufferIO;
use Studiometa\Foehn\Bergamot\Installer;
use Studiometa\Foehn\Bergamot\Lock;
use Studiometa\Foehn\Bergamot\Plugin;

beforeEach(function () {
    $this->directory = bergamotTempDirectory();
    $this->io = new BufferIO();
    $this->downloads = [];
    $this->contents = [
        'https://example.test/bergamot-engine-1/foehn-bergamot-linux-x86_64' => 'binary',
        'https://models.test/a/model.bin' => 'model',
        'https://models.test/a/lex.bin' => 'lex',
        'https://models.test/a/vocab.spm' => 'vocab',
    ];

    file_put_contents($this->directory . '/LICENSE-MPL', 'licence');
    file_put_contents($this->directory . '/NOTICE', 'notice');

    $this->installer = function (array $data, ?string $platform = 'linux-x86_64'): Installer {
        return new Installer(
            $this->io,
            new Lock($data),
            $this->directory,
            $this->directory . '/cache',
            function (string $url, string $to): void {
                $this->downloads[] = $url;
                file_put_contents($to, $this->contents[$url] ?? 'unexpected');
            },
            $platform,
        );
    };
});

afterEach(function () {
    bergamotRemoveDirectory($this->directory);
});

it('installs the binary, the models and the configuration', function () {
    ($this->installer)(bergamotLockData('binary', 'model'))->install(['en-fr']);

    expect($this->directory . '/bin/foehn-bergamot')->toBeFile()->and(is_executable($this->directory . '/bin/foehn-bergamot'))->toBeTrue()
        ->and(file_get_contents($this->directory . '/bin/foehn-bergamot'))->toBe('binary')
        ->and(file_get_contents($this->directory . '/bin/LICENSE-MPL'))->toBe('licence')
        ->and(file_get_contents($this->directory . '/bin/NOTICE'))->toBe('notice')
        ->and(file_get_contents($this->directory . '/models/en-fr/model.enfr.intgemm.alphas.bin'))->toBe('model')
        ->and(file_get_contents($this->directory . '/models/en-fr/config.yml'))->toContain($this->directory . '/models/en-fr/vocab.enfr.spm');
});

it('skips the files that are present with the right hash', function () {
    ($this->installer)(bergamotLockData('binary', 'model'))->install(['en-fr']);
    $this->downloads = [];
    ($this->installer)(bergamotLockData('binary', 'model'))->install(['en-fr']);

    expect($this->downloads)->toBe([]);
});

it('uses the cache for a file that is missing', function () {
    ($this->installer)(bergamotLockData('binary', 'model'))->install(['en-fr']);
    unlink($this->directory . '/models/en-fr/vocab.enfr.spm');
    $this->downloads = [];
    ($this->installer)(bergamotLockData('binary', 'model'))->install(['en-fr']);

    expect($this->downloads)->toBe([])->and($this->directory . '/models/en-fr/vocab.enfr.spm')->toBeFile();
});

it('downloads again a file with the wrong content', function () {
    ($this->installer)(bergamotLockData('binary', 'model'))->install(['en-fr']);
    file_put_contents($this->directory . '/models/en-fr/lex.50.50.enfr.s2t.bin', 'broken');
    $this->downloads = [];
    ($this->installer)(bergamotLockData('binary', 'model'))->install(['en-fr']);

    expect(file_get_contents($this->directory . '/models/en-fr/lex.50.50.enfr.s2t.bin'))->toBe('lex');
});

it('decompresses a gzip file', function () {
    $this->contents['https://models.test/a/model.bin'] = gzencode('model');
    ($this->installer)(bergamotLockData('binary', 'model', gzip: true))->install(['en-fr']);

    expect(file_get_contents($this->directory . '/models/en-fr/model.enfr.intgemm.alphas.bin'))->toBe('model');
});

it('does not write a file whose hash does not match, and does not make it executable', function () {
    $this->contents['https://example.test/bergamot-engine-1/foehn-bergamot-linux-x86_64'] = 'tampered';

    ($this->installer)(bergamotLockData('binary', 'model'))->install(['en-fr']);

    expect($this->directory . '/bin/foehn-bergamot')->not->toBeFile()
        ->and($this->io->getOutput())->toContain('does not match the lock file')
        ->and($this->directory . '/models/en-fr/config.yml')->toBeFile();
});

it('warns and does not fail when no engine is released', function () {
    ($this->installer)(bergamotLockData('binary', 'model', null))->install(['en-fr']);

    expect($this->io->getOutput())->toContain('No engine is released yet')
        ->and($this->directory . '/bin')->not->toBeDirectory()
        ->and($this->downloads)->toBe([]);
});

it('warns and does not fail on an unsupported platform', function () {
    ($this->installer)(bergamotLockData('binary', 'model'), null)->install(['en-fr']);

    expect($this->io->getOutput())->toContain('no binary for this system')->and($this->downloads)->toBe([]);
});

it('warns when the release has no binary for the platform', function () {
    ($this->installer)(bergamotLockData('binary', 'model'), 'linux-arm64')->install(['en-fr']);

    expect($this->io->getOutput())->toContain('no binary for linux-arm64');
});

it('warns about a pair that the lock does not pin', function () {
    ($this->installer)(bergamotLockData('binary', 'model'))->install(['en-pt']);

    expect($this->io->getOutput())->toContain('no models for "en-pt"');
});

it('warns about a pair that is not a pair', function () {
    ($this->installer)(bergamotLockData('binary', 'model'))->install(['../x']);

    expect($this->io->getOutput())->toContain('is not a language pair');
});

it('does nothing without a language', function () {
    ($this->installer)(bergamotLockData('binary', 'model'))->install([]);

    expect($this->io->getOutput())->toBe('')->and($this->downloads)->toBe([]);
});

it('reads the languages of the root package', function () {
    expect(Plugin::languages(['foehn-bergamot' => ['languages' => ['en-fr', ' fr-en ', 'en-fr', 3]]]))->toBe(['en-fr', 'fr-en'])
        ->and(Plugin::languages([]))->toBe([])
        ->and(Plugin::languages(['foehn-bergamot' => ['languages' => 'en-fr']]))->toBe([]);
});

