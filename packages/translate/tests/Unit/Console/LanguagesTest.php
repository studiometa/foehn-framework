<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Console\Languages;

beforeEach(function () {
    $this->config = new TranslationConfig(languages: [
        'fr' => ['locale' => 'fr_FR'],
        'de' => ['locale' => 'de_DE'],
        'es' => ['locale' => 'es_ES'],
    ]);
});

describe('Languages', function () {
    it('selects all the languages of the config by default', function () {
        expect(array_keys(Languages::select($this->config, [])))->toBe(['fr', 'de', 'es']);
    });

    it('selects one language', function () {
        expect(array_keys(Languages::select($this->config, ['language' => 'de'])))->toBe(['de']);
    });

    it('selects a list of languages, and ignores the spaces and the empty codes', function () {
        expect(array_keys(Languages::select($this->config, ['language' => 'es, de,,'])))->toBe(['es', 'de']);
    });

    it('selects all the languages for a value with no code', function () {
        expect(array_keys(Languages::select($this->config, ['language' => ','])))->toBe(['fr', 'de', 'es']);
    });

    it('refuses a language that is not in the config', function () {
        Languages::select($this->config, ['language' => 'de,xx']);
    })->throws(InvalidArgumentException::class, 'The language "xx" is not in TranslationConfig::$languages');
});
