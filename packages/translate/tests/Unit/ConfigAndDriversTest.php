<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Contracts\Translator;
use Studiometa\Foehn\Translate\Drivers\BergamotTranslator;
use Studiometa\Foehn\Translate\Drivers\FakeTranslator;
use Studiometa\Foehn\Translate\Drivers\Translators;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Exceptions\UnavailableException;
use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Bergamot\Bergamot;

describe('TranslationConfig', function () {
    it('has no language by default', function () {
        $config = new TranslationConfig();

        expect($config->targets())->toBe([]);
        expect($config->source)->toBe('en');
        expect($config->driver)->toBe('bergamot');
    });

    it('accepts the post statuses of a translation, and no other', function () {
        foreach (['draft', 'pending', 'private', 'publish'] as $status) {
            expect((new TranslationConfig(postStatus: $status))->postStatus)->toBe($status);
        }

        expect(fn() => new TranslationConfig(postStatus: 'trash'))->toThrow(InvalidArgumentException::class, '"trash"');
    });

    it('derives the pair from the source and the code, and the driver from the default', function () {
        $config = new TranslationConfig(source: 'fr', languages: [
            'de' => ['locale' => 'de_DE'],
            'en' => ['locale' => 'en_GB', 'pair' => 'fr-en', 'driver' => 'fake'],
            'pt' => ['locale' => 'pt_BR', 'pair' => 'fr-pt'],
        ]);
        $targets = $config->targets();

        expect(array_keys($targets))->toBe(['de', 'en', 'pt']);
        expect([$targets['de']->locale, $targets['de']->pair, $targets['de']->driver])->toBe(['de_DE', 'fr-de', 'bergamot']);
        expect([$targets['en']->pair, $targets['en']->driver])->toBe(['fr-en', 'fake']);
        expect([$targets['de']->from(), $targets['de']->to()])->toBe(['fr', 'de']);
        expect($config->target('pt')->locale)->toBe('pt_BR');
    });

    it('says which languages exist when a code is not one of them', function () {
        $config = new TranslationConfig(languages: ['fr' => ['locale' => 'fr_FR'], 'de' => ['locale' => 'de_DE']]);

        expect(fn() => $config->target('es'))->toThrow(InvalidArgumentException::class, 'The language "es" is not in TranslationConfig::$languages (fr, de).');
    });

    it('puts the memory and the themes in the languages directory', function () {
        $config = new TranslationConfig(directory: '/srv/languages/');

        expect($config->directory())->toBe('/srv/languages');
        expect($config->memoryDirectory())->toBe('/srv/languages/foehn-translate');
        expect($config->themesDirectory())->toBe('/srv/languages/themes');
        expect((new TranslationConfig())->directory())->toBe(rtrim(WP_LANG_DIR, '/'));
    });
});

describe('Translators', function () {
    it('gives the driver that the language names', function () {
        $config = new TranslationConfig(languages: ['fr' => ['locale' => 'fr_FR'], 'de' => ['locale' => 'de_DE', 'driver' => 'fake']]);
        $translators = new Translators();

        expect($translators->for($config->target('fr')))->toBeInstanceOf(BergamotTranslator::class);
        expect($translators->for($config->target('de')))->toBeInstanceOf(FakeTranslator::class);
    });

    it('refuses a driver that does not exist', function () {
        $config = new TranslationConfig(languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'deepl']]);

        expect(fn() => (new Translators())->for($config->target('fr')))->toThrow(TranslatorException::class, 'Unknown driver "deepl" for the language "fr"');
    });
});

describe('BergamotTranslator', function () {
    beforeEach(function () {
        $this->directory = translateTempDirectory();
    });

    afterEach(function () {
        translateRemoveDirectory($this->directory);
    });

    it('is a translator that says it is the bergamot driver', function () {
        $translator = new BergamotTranslator();

        expect($translator)->toBeInstanceOf(Translator::class);
        expect($translator->name())->toBe('bergamot');
    });

    it('throws an UnavailableException with the reason when the engine is not installed', function () {
        $translator = new BergamotTranslator(new Bergamot($this->directory));

        expect(fn() => $translator->translate(['Hello'], 'en', 'fr', Format::Text))
            ->toThrow(UnavailableException::class, 'The engine is not installed');
    });

    it('translates a batch with the engine of the pair, in the format of the texts', function () {
        mkdir($this->directory . '/bin', 0o777, true);
        mkdir($this->directory . '/models/en-fr', 0o777, true);
        file_put_contents($this->directory . '/models/en-fr/config.yml', "models:\n");
        // A fake engine: it gives back each text with its kind byte (T or H) as a prefix.
        file_put_contents($this->directory . '/bin/foehn-bergamot', <<<'PHP'
            #!/usr/bin/env php
            <?php
            foreach (explode("\0", rtrim(stream_get_contents(STDIN), "\0")) as $record) {
                echo $record[0], ':', substr($record, 1), "\0";
            }
            PHP);
        chmod($this->directory . '/bin/foehn-bergamot', 0o755);

        $translator = new BergamotTranslator(new Bergamot($this->directory));

        expect($translator->translate(['One', 'Two'], 'en', 'fr', Format::Text))->toBe(['T:One', 'T:Two']);
        expect($translator->translate(['<b>One</b>'], 'en', 'fr', Format::Html))->toBe(['H:<b>One</b>']);
        expect($translator->translate([], 'en', 'fr', Format::Html))->toBe([]);
    });

    it('throws a TranslatorException that is not an UnavailableException when the engine fails', function () {
        mkdir($this->directory . '/bin', 0o777, true);
        mkdir($this->directory . '/models/en-fr', 0o777, true);
        file_put_contents($this->directory . '/models/en-fr/config.yml', "models:\n");
        file_put_contents($this->directory . '/bin/foehn-bergamot', "#!/bin/sh\necho broken >&2\nexit 3\n");
        chmod($this->directory . '/bin/foehn-bergamot', 0o755);

        $call = fn() => (new BergamotTranslator(new Bergamot($this->directory)))->translate(['Hello'], 'en', 'fr', Format::Text);

        expect($call)->toThrow(TranslatorException::class, 'The engine exited with code 3');

        try {
            $call();
        } catch (TranslatorException $exception) {
            expect($exception)->not->toBeInstanceOf(UnavailableException::class);
        }
    });
});
