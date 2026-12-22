<?php

declare(strict_types=1);

use Studiometa\Foehn\Settings\Setting;
use Studiometa\Foehn\Settings\Settings;
use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Content\Outcome;
use Studiometa\Foehn\Translate\Content\SegmentTranslator;
use Studiometa\Foehn\Translate\Content\Status;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
use Studiometa\Foehn\Translate\Options\OptionsTranslator;
use Studiometa\Foehn\Translate\Options\Texts;
use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Tests\Support\RecordingTranslator;

beforeEach(function () {
    wp_stub_reset();
    stringStubsReset();
    Settings::clear();
    $GLOBALS['wp_stub_term_meta'] = [];
    $GLOBALS['wp_stub_options'] = ['banner' => 'Hello'];
    Settings::register('texts', ['banner' => Setting::string(translatable: true)], stdClass::class);
    stringStub('blogname', 'Gardens');

    $this->directory = translateTempDirectory();
    $this->language = new TargetLanguage('fr', 'fr_FR', 'en-fr', 'fake');
    $this->recorder = new RecordingTranslator();
    $this->segments = fn(): SegmentTranslator => new SegmentTranslator(
        new TranslationMemory($this->directory),
        $this->recorder,
        $this->language,
        Budget::unlimited(),
    );
    $this->translator = new OptionsTranslator();
});

afterEach(function () {
    stringStubsReset();
    Settings::clear();
    translateRemoveDirectory($this->directory);
});

describe('OptionsTranslator', function () {
    it('lists the strings, then the settings', function () {
        expect($this->translator->sources())->toBe(['string:' . md5('Gardens'), 'setting:banner']);
        expect(OptionsTranslator::kind('string:abc'))->toBe('string');
        expect(OptionsTranslator::kind('setting:banner'))->toBe('setting');
    });

    it('names an option for the output', function () {
        expect($this->translator->label('string:' . md5('Gardens')))->toBe('string:blogname');
        expect($this->translator->label('string:unknown'))->toBe('string:unknown');
        expect($this->translator->label('setting:banner'))->toBe('setting:banner');
    });

    it('translates a string and a setting, and gives their status', function () {
        foreach ($this->translator->sources() as $key) {
            expect($this->translator->status($key, 'fr'))->toBe(Status::Untranslated);
            expect($this->translator->translate($key, $this->language, ($this->segments)()))->toBe(Outcome::Created);
            expect($this->translator->status($key, 'fr'))->toBe(Status::Translated);
        }

        expect($GLOBALS['pll_stub_mo']['fr'])->toBe(['Gardens' => '[fr] Gardens']);
        expect($GLOBALS['wp_stub_options']['banner_fr'])->toBe('[fr] Hello');
    });

    it('refuses a string that Polylang does not know', function () {
        expect(fn() => $this->translator->status('string:unknown', 'fr'))->toThrow(InvalidArgumentException::class);
        expect(fn() => $this->translator->translate('string:unknown', $this->language, ($this->segments)()))
            ->toThrow(InvalidArgumentException::class, 'Polylang has no registered string "unknown".');
    });
});

describe('Texts', function () {
    it('knows the values that are texts', function () {
        expect(Texts::wanted('Hello'))->toBeTrue();
        expect(Texts::wanted('<p>Hello</p>'))->toBeTrue();
        expect(Texts::wanted(''))->toBeFalse();
        expect(Texts::wanted('42'))->toBeFalse();
        expect(Texts::wanted('hello@example.test'))->toBeFalse();
    });

    it('translates texts with one call, and leaves a value that is not a text', function () {
        $directory = translateTempDirectory();
        $recorder = new RecordingTranslator();
        $segments = new SegmentTranslator(
            new TranslationMemory($directory),
            $recorder,
            new TargetLanguage('fr', 'fr_FR', 'en-fr', 'fake'),
            Budget::unlimited(),
        );

        $translations = Texts::translate(['Hello', '<p>Hi</p>', '42', 'Hello'], $segments);

        expect($translations)->toBe(['Hello' => '[fr] Hello', '<p>Hi</p>' => '[fr] <p>Hi</p>', '42' => '42']);
        expect($recorder->calls)->toHaveCount(2);
        expect(Texts::translate(['42'], $segments))->toBe(['42' => '42']);
        expect($recorder->calls)->toHaveCount(2);

        translateRemoveDirectory($directory);
    });
});
