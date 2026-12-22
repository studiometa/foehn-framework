<?php

declare(strict_types=1);

use Studiometa\Foehn\Settings\Setting;
use Studiometa\Foehn\Settings\Settings;
use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Content\Outcome;
use Studiometa\Foehn\Translate\Content\SegmentTranslator;
use Studiometa\Foehn\Translate\Content\Status;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
use Studiometa\Foehn\Translate\Options\SettingTranslator;
use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Tests\Support\RecordingTranslator;

beforeEach(function () {
    wp_stub_reset();
    Settings::clear();
    $GLOBALS['pll_stub_languages'] = ['en' => 'English', 'fr' => 'Français'];
    $GLOBALS['wp_stub_options'] = [
        'banner' => 'Hello',
        'phone' => '0102',
        'empty' => '',
        'link' => 'https://example.test',
    ];

    Settings::register(
        'texts',
        [
            'banner' => Setting::string(translatable: true),
            'phone' => Setting::string(),
            'empty' => Setting::string(translatable: true),
            'link' => Setting::string(control: 'url', translatable: true),
            'enabled' => Setting::bool(),
        ],
        stdClass::class,
    );

    $this->directory = translateTempDirectory();
    $this->language = new TargetLanguage('fr', 'fr_FR', 'en-fr', 'fake');
    $this->segments = fn(): SegmentTranslator => new SegmentTranslator(
        new TranslationMemory($this->directory),
        new RecordingTranslator(),
        $this->language,
        Budget::unlimited(),
    );
    $this->translator = new SettingTranslator();
});

afterEach(function () {
    unset($GLOBALS['wp_stub_failing_options']);
    Settings::clear();
    translateRemoveDirectory($this->directory);
});

describe('SettingTranslator review', function () {
    it('finds a setting that a person changed and whose source changed since', function () {
        expect($this->translator->editedOutdated('banner', 'fr'))->toBeFalse();

        $this->translator->translate('banner', $this->language, ($this->segments)());

        expect($this->translator->editedOutdated('banner', 'fr'))->toBeFalse();

        $GLOBALS['wp_stub_options']['banner_fr'] = 'Mine';

        expect($this->translator->editedOutdated('banner', 'fr'))->toBeFalse();

        $GLOBALS['wp_stub_options']['banner'] = 'Hello again';

        expect($this->translator->editedOutdated('banner', 'fr'))->toBeTrue();
        expect(new \Studiometa\Foehn\Translate\Options\OptionsTranslator()->editedOutdated('setting:banner', 'fr'))->toBeTrue();
        expect(new \Studiometa\Foehn\Translate\Options\OptionsTranslator()->editedOutdated('string:x', 'fr'))->toBeFalse();
    });
});

describe('SettingTranslator', function () {
    it('lists the translatable settings that have a text', function () {
        expect($this->translator->names())->toBe(['banner']);
    });

    it('translates an empty translation', function () {
        expect($this->translator->status('banner', 'fr'))->toBe(Status::Untranslated);
        expect($this->translator->translate('banner', $this->language, ($this->segments)()))->toBe(Outcome::Created);

        expect($GLOBALS['wp_stub_options']['banner_fr'])->toBe('[fr] Hello');
        expect($GLOBALS['wp_stub_options']['banner'])->toBe('Hello');
        expect($this->translator->status('banner', 'fr'))->toBe(Status::Translated);
        expect($this->translator->translate('banner', $this->language, ($this->segments)()))->toBe(Outcome::UpToDate);
    });

    it('translates the setting again when its source changed and nobody changed the translation', function () {
        $this->translator->translate('banner', $this->language, ($this->segments)());
        $GLOBALS['wp_stub_options']['banner'] = 'Welcome';

        expect($this->translator->status('banner', 'fr'))->toBe(Status::Outdated);
        expect($this->translator->translate('banner', $this->language, ($this->segments)()))->toBe(Outcome::Updated);
        expect($GLOBALS['wp_stub_options']['banner_fr'])->toBe('[fr] Welcome');
    });

    it('never overwrites a translation that a person wrote', function () {
        $GLOBALS['wp_stub_options']['banner_fr'] = 'Bonjour';

        expect($this->translator->status('banner', 'fr'))->toBe(Status::Unmanaged);
        expect($this->translator->translate('banner', $this->language, ($this->segments)()))->toBe(Outcome::Unmanaged);
        expect($GLOBALS['wp_stub_options']['banner_fr'])->toBe('Bonjour');
    });

    it('never overwrites a translation of Føhn that a person changed, even when the source changed', function () {
        $this->translator->translate('banner', $this->language, ($this->segments)());
        $GLOBALS['wp_stub_options']['banner_fr'] = 'Bonjour';
        $GLOBALS['wp_stub_options']['banner'] = 'Welcome';

        expect($this->translator->translate('banner', $this->language, ($this->segments)()))->toBe(Outcome::Edited);
        expect($GLOBALS['wp_stub_options']['banner_fr'])->toBe('Bonjour');
    });

    it('fails and records nothing when the setting cannot be written', function () {
        $GLOBALS['wp_stub_failing_options'] = ['banner_fr'];

        expect($this->translator->translate('banner', $this->language, ($this->segments)()))->toBe(Outcome::Failed);
        expect($GLOBALS['wp_stub_options'])->not->toHaveKey(SettingTranslator::RECORD);
        expect($GLOBALS['wp_stub_options'])->not->toHaveKey('banner_fr');
    });

    it('is not a failure when the write changes nothing because the value is the translation', function () {
        $GLOBALS['wp_stub_options']['banner_fr'] = '[fr] Hello';

        expect($this->translator->translate('banner', $this->language, ($this->segments)()))
            ->not
            ->toBe(Outcome::Failed);
    });

    it('takes a value that is not text as an empty translation', function () {
        $GLOBALS['wp_stub_options']['banner_fr'] = ['a'];

        expect($this->translator->status('banner', 'fr'))->toBe(Status::Untranslated);
    });

    it('keeps the record when the option is not an array', function () {
        $GLOBALS['wp_stub_options'][SettingTranslator::RECORD] = 'broken';

        expect($this->translator->translate('banner', $this->language, ($this->segments)()))->toBe(Outcome::Created);
        expect($GLOBALS['wp_stub_options'][SettingTranslator::RECORD]['fr']['banner']['source'])->toBe(sha1('Hello'));
    });
});

describe('SettingTranslator learning', function () {
    it('learns what a person wrote in a setting that Føhn translated', function () {
        $this->translator->translate('banner', $this->language, ($this->segments)());
        $GLOBALS['wp_stub_options']['banner_fr'] = 'Bienvenue';
        $segments = ($this->segments)();

        expect($this->translator->translate('banner', $this->language, $segments))->toBe(Outcome::Edited);
        expect($segments->harvest->learned)->toBe(1);
        expect(new TranslationMemory($this->directory)->getEntries('en', 'fr', Studiometa\Foehn\Translate\Format::Text, ['Hello']))->toBe(['Hello' => ['Bienvenue', 'human']]);
    });

    it('learns nothing when the source changed since, or when a person wrote the translation', function () {
        $GLOBALS['wp_stub_options']['banner_fr'] = 'Bonjour';
        $segments = ($this->segments)();

        $this->translator->translate('banner', $this->language, $segments);

        expect($segments->harvest->learned)->toBe(0);

        unset($GLOBALS['wp_stub_options']['banner_fr']);
        $this->translator->translate('banner', $this->language, ($this->segments)());
        $GLOBALS['wp_stub_options']['banner_fr'] = 'Bienvenue';
        $GLOBALS['wp_stub_options']['banner'] = 'Welcome';
        $segments = ($this->segments)();

        $this->translator->translate('banner', $this->language, $segments);

        expect($segments->harvest->learned)->toBe(0);
    });
});
