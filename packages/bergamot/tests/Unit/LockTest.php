<?php

declare(strict_types=1);

use Studiometa\Foehn\Bergamot\Lock;

it('reads the lock file of the package', function () {
    $lock = Lock::fromFile(dirname(__DIR__, 2) . '/engine.lock.json');

    expect($lock->pairs())->toBe(['en-fr', 'fr-en', 'en-de', 'de-en', 'en-es', 'es-en', 'en-it', 'it-en']);

    foreach ($lock->pairs() as $pair) {
        $roles = array_map(static fn($file) => $file->role, $lock->modelFiles($pair));

        expect($roles)->toBe(['model', 'lex', 'vocab']);
    }
});

it('pins a binary for each platform of the released engine', function () {
    $lock = Lock::fromFile(dirname(__DIR__, 2) . '/engine.lock.json');

    expect($lock->engineTag())->toMatch('/^bergamot-engine-\d+$/')
        ->and($lock->binary('linux-x86_64'))->not->toBeNull()
        ->and($lock->binary('linux-arm64'))->not->toBeNull();
});

it('builds the URL of a binary from the tag', function () {
    $lock = new Lock(bergamotLockData('binary'));
    $binary = $lock->binary('linux-x86_64');

    expect($lock->engineTag())->toBe('bergamot-engine-1')
        ->and($binary->url)->toBe('https://example.test/bergamot-engine-1/foehn-bergamot-linux-x86_64')
        ->and($binary->sha256)->toBe(hash('sha256', 'binary'));
});

it('has no binary for a platform without a hash', function () {
    expect((new Lock(bergamotLockData('binary')))->binary('linux-arm64'))->toBeNull();
});

it('has no binary for an unknown platform', function () {
    expect((new Lock(bergamotLockData('binary')))->binary('linux-riscv'))->toBeNull();
});

it('builds the URL of a model file from its location', function () {
    $files = (new Lock(bergamotLockData('b', 'm')))->modelFiles('en-fr');

    expect($files[0]->url)->toBe('https://models.test/a/model.bin')->and($files[0]->compression)->toBeNull();
});

it('reads the compression of a file', function () {
    $files = (new Lock(bergamotLockData('b', 'm', gzip: true)))->modelFiles('en-fr');

    expect($files[0]->compression)->toBe('gzip');
});

it('has no files for a pair it does not pin', function () {
    expect((new Lock(bergamotLockData('b')))->modelFiles('en-pt'))->toBeNull();
});

it('refuses a hash that is not a SHA-256', function () {
    $data = bergamotLockData('b');
    $data['models']['pairs']['en-fr']['files'][0]['sha256'] = 'abc';

    (new Lock($data))->modelFiles('en-fr');
})->throws(InvalidArgumentException::class);

it('refuses a file that cannot be read or is not JSON', function () {
    Lock::fromFile('/nonexistent/engine.lock.json');
})->throws(InvalidArgumentException::class);

it('refuses invalid JSON', function () {
    $directory = bergamotTempDirectory();
    file_put_contents($directory . '/lock.json', '{nope');

    try {
        Lock::fromFile($directory . '/lock.json');
    } finally {
        bergamotRemoveDirectory($directory);
    }
})->throws(InvalidArgumentException::class);


it('lists the pairs that it pins', function () {
    expect((new Lock(bergamotLockData('b')))->pairs())->toBe(['en-fr'])
        ->and((new Lock([]))->pairs())->toBe([])
        ->and((new Lock(['models' => ['pairs' => 'x']]))->pairs())->toBe([]);
});

it('refuses a lock file that is not an object', function () {
    $directory = bergamotTempDirectory();
    file_put_contents($directory . '/lock.json', '"text"');

    try {
        expect(fn() => Lock::fromFile($directory . '/lock.json'))->toThrow(InvalidArgumentException::class, 'must hold an object');
    } finally {
        bergamotRemoveDirectory($directory);
    }
});

it('refuses a model file with missing fields', function () {
    $data = bergamotLockData('b');
    unset($data['models']['pairs']['en-fr']['files'][0]['location']);

    expect(fn() => (new Lock($data))->modelFiles('en-fr'))->toThrow(InvalidArgumentException::class, 'is not valid');
});

it('has no files for a pair without a URL template or a file list', function () {
    $data = bergamotLockData('b');
    $noFiles = $data;
    unset($data['models']['url'], $noFiles['models']['pairs']['en-fr']['files']);

    expect((new Lock($data))->modelFiles('en-fr'))->toBeNull()
        ->and((new Lock($noFiles))->modelFiles('en-fr'))->toBeNull();
});

it('has no binary without a URL template or a file name', function () {
    $data = bergamotLockData('b');
    $noFile = $data;
    unset($data['engine']['url'], $noFile['engine']['binaries']['linux-x86_64']['file']);

    expect((new Lock($data))->binary('linux-x86_64'))->toBeNull()
        ->and((new Lock($noFile))->binary('linux-x86_64'))->toBeNull();
});
