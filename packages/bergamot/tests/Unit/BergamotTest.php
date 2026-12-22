<?php

declare(strict_types=1);

use Studiometa\Foehn\Bergamot\Bergamot;
use Studiometa\Foehn\Bergamot\Format;
use Studiometa\Foehn\Bergamot\TranslationException;
use Studiometa\Foehn\Bergamot\UnavailableException;

/**
 * A package directory with a fake engine: a PHP script that upper-cases each record and drops its kind byte.
 */
function fakeEngine(string $directory, string $body = ''): void
{
    mkdir($directory . '/bin', 0o777, true);
    mkdir($directory . '/models/en-fr', 0o777, true);
    file_put_contents($directory . '/models/en-fr/config.yml', "models:\n");
    file_put_contents(
        $directory . '/bin/foehn-bergamot',
        "#!/usr/bin/env php\n<?php\n" . $body . <<<'PHP'
        $records = explode("\0", rtrim(stream_get_contents(STDIN), "\0"));
        foreach ($records as $record) {
            echo strtoupper(substr($record, 1)), "\0";
        }
        PHP,
    );
    chmod($directory . '/bin/foehn-bergamot', 0o755);
}

beforeEach(function () {
    $this->directory = bergamotTempDirectory();
});

afterEach(function () {
    bergamotRemoveDirectory($this->directory);
});

it('is unavailable without the binary', function () {
    $bergamot = new Bergamot($this->directory);

    expect($bergamot->available('en-fr'))->toBeFalse()->and($bergamot->unavailableReason('en-fr'))->toContain('not installed');
});

it('is unavailable without the models of the pair', function () {
    fakeEngine($this->directory);
    $bergamot = new Bergamot($this->directory);

    expect($bergamot->available('en-fr'))->toBeTrue()
        ->and($bergamot->available('fr-en'))->toBeFalse()
        ->and($bergamot->unavailableReason('fr-en'))->toContain('models');
});

it('is unavailable when a file of the config is missing', function () {
    fakeEngine($this->directory);
    $models = $this->directory . '/models/en-fr';
    file_put_contents($models . '/model.bin', 'x');
    file_put_contents($models . '/vocab.spm', 'x');
    file_put_contents(
        $models . '/config.yml',
        "models:\n  - $models/model.bin\nvocabs:\n  - $models/vocab.spm\n  - $models/vocab.spm\nshortlist:\n  - $models/lex.bin\n  - false\nbeam-size: 1\n",
    );
    $bergamot = new Bergamot($this->directory);

    expect($bergamot->available('en-fr'))->toBeFalse()
        ->and($bergamot->unavailableReason('en-fr'))->toContain($models . '/lex.bin')->toContain('missing');

    file_put_contents($models . '/lex.bin', 'x');

    expect($bergamot->available('en-fr'))->toBeTrue();

    unlink($models . '/model.bin');

    expect($bergamot->unavailableReason('en-fr'))->toContain('model.bin');
});

it('finds the files of a config with relative names next to the config', function () {
    fakeEngine($this->directory);
    $models = $this->directory . '/models/en-fr';
    file_put_contents($models . '/model.bin', 'x');
    file_put_contents($models . '/vocab.spm', 'x');
    file_put_contents(
        $models . '/config.yml',
        "relative-paths: true\nmodels:\n  - model.bin\nvocabs:\n  - vocab.spm\n  - vocab.spm\nshortlist:\n  - lex.bin\n  - false\n",
    );
    $bergamot = new Bergamot($this->directory);

    expect($bergamot->unavailableReason('en-fr'))->toContain($models . '/lex.bin');

    file_put_contents($models . '/lex.bin', 'x');

    expect($bergamot->available('en-fr'))->toBeTrue();
});

it('is unavailable for a string that is not a pair', function () {
    expect((new Bergamot($this->directory))->available('../en-fr'))->toBeFalse();
});

it('throws when it translates without the engine', function () {
    (new Bergamot($this->directory))->translate('en-fr', ['Hello']);
})->throws(UnavailableException::class);

it('translates a batch, one record for each text', function () {
    fakeEngine($this->directory);

    $result = (new Bergamot($this->directory))->translate('en-fr', ['Hello', '<p>World</p>', 'Été'], [Format::Text, Format::Html, Format::Text]);

    expect($result)->toBe(['HELLO', '<P>WORLD</P>', 'ÉTé']);
});

it('uses one format for all texts', function () {
    fakeEngine($this->directory);

    expect((new Bergamot($this->directory))->translate('en-fr', ['a', 'b'], Format::Html))->toBe(['A', 'B']);
});

it('translates nothing for no text', function () {
    fakeEngine($this->directory);

    expect((new Bergamot($this->directory))->translate('en-fr', []))->toBe([]);
});

it('translates a large batch', function () {
    fakeEngine($this->directory);
    $texts = array_fill(0, 3000, str_repeat('word ', 40));

    expect(count((new Bergamot($this->directory))->translate('en-fr', $texts)))->toBe(3000);
});

it('fails when the engine exits with an error', function () {
    fakeEngine($this->directory, "fwrite(STDERR, 'model broken'); exit(3);\n");

    (new Bergamot($this->directory))->translate('en-fr', ['Hello']);
})->throws(TranslationException::class, 'exited with code 3: model broken');

it('fails when the engine gives fewer translations than texts', function () {
    fakeEngine($this->directory, "echo 'ONE', \"\\0\"; exit(0);\n");

    (new Bergamot($this->directory))->translate('en-fr', ['a', 'b']);
})->throws(TranslationException::class, 'gave 1 translations for 2 texts');

it('fails when the engine takes too long', function () {
    fakeEngine($this->directory, "sleep(5);\n");

    (new Bergamot($this->directory))->translate('en-fr', ['Hello'], timeout: 1);
})->throws(TranslationException::class, 'took more than 1 seconds');

