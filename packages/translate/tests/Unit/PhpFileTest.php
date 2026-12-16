<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Drivers\BergamotTranslator;
use Studiometa\Foehn\Translate\PhpFile;

beforeEach(function () {
    $this->directory = translateTempDirectory();
});

afterEach(function () {
    chmod($this->directory, 0o777);
    translateRemoveDirectory($this->directory);
});

describe('PhpFile', function () {
    it('cannot create a directory under a file', function () {
        file_put_contents($this->directory . '/file', 'x');

        expect(fn() => quietly(fn() => PhpFile::write($this->directory . '/file/sub/data.php', ['a' => 1])))
            ->toThrow(RuntimeException::class, 'Cannot create the directory');
        expect(fn() => quietly(fn() => PhpFile::locked($this->directory . '/file/sub/data.php', fn() => 1)))
            ->toThrow(RuntimeException::class, 'Cannot create the directory');
    });

    it('cannot write in a directory that is read-only', function () {
        chmod($this->directory, 0o555);

        if (is_writable($this->directory)) {
            $this->markTestSkipped('The directory is writable for this user.');
        }

        expect(fn() => quietly(fn() => PhpFile::write($this->directory . '/data.php', ['a' => 1])))
            ->toThrow(RuntimeException::class, 'Cannot write');
    });

    it('removes its temporary file when it cannot move it', function () {
        mkdir($this->directory . '/target.php');

        expect(fn() => quietly(fn() => PhpFile::write($this->directory . '/target.php', ['a' => 1])))
            ->toThrow(RuntimeException::class, 'Cannot move');
        expect(glob($this->directory . '/*.tmp'))->toBe([]);
    });

    it('cannot open the lock file', function () {
        mkdir($this->directory . '/data.php.lock');

        expect(fn() => quietly(fn() => PhpFile::locked($this->directory . '/data.php', fn() => 1)))
            ->toThrow(RuntimeException::class, 'Cannot open the lock file');
    });

    it('returns what the callback returns while it holds the lock', function () {
        expect(PhpFile::locked($this->directory . '/data.php', fn() => 'done'))->toBe('done');
    });
});

describe('the default config file', function () {
    it('has no language', function () {
        $config = require dirname(__DIR__, 2) . '/src/Config/translation.config.php';

        expect($config)->toBeInstanceOf(TranslationConfig::class);
        expect($config->targets())->toBe([]);
    });
});

describe('BergamotTranslator', function () {
    it('has a name and a version', function () {
        $translator = new BergamotTranslator();

        expect($translator->name())->toBe('bergamot');
        expect($translator->version())->toBe('bergamot');
    });
});
