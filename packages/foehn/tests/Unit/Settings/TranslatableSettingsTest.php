<?php

declare(strict_types=1);

use Studiometa\Foehn\Settings\Setting;
use Studiometa\Foehn\Settings\Settings;

beforeEach(function () {
    wp_stub_reset();
    Settings::clear();
    $GLOBALS['pll_stub_languages'] = ['en' => 'English', 'fr' => 'Français'];
    $GLOBALS['wp_stub_options'] = ['tagline' => 'Hello', 'tagline_fr' => 'Bonjour', 'phone' => '0102'];

    Settings::register(
        'texts',
        [
            'tagline' => Setting::string(translatable: true),
            'phone' => Setting::string(),
        ],
        stdClass::class,
    );
});

afterEach(function () {
    unset($GLOBALS['wp_stub_is_admin']);
});

describe('Settings, translatable', function () {
    it('is not translatable unless it asks', function () {
        expect(Setting::string()->translatable)->toBeFalse();
        expect(Setting::string(translatable: true)->translatable)->toBeTrue();
    });

    it('refuses a translatable select, which cannot leave a translation empty', function () {
        expect(fn() => Setting::string(options: ['a' => 'A', 'b' => 'B'], translatable: true))
            ->toThrow(InvalidArgumentException::class);
    });

    it('stores the default language in {name} and the others in {name}_{lang}', function () {
        expect(Settings::option('tagline', null))->toBe('tagline');
        expect(Settings::option('tagline', 'fr'))->toBe('tagline_fr');
        expect(Settings::group('texts', 'fr'))->toBe('texts_fr');
    });

    it('reads the current language on the front end', function () {
        $GLOBALS['pll_stub_current'] = 'fr';

        expect(Settings::get('tagline'))->toBe('Bonjour');
        expect(Settings::get('phone'))->toBe('0102');
    });

    it('reads the default language in the default language', function () {
        $GLOBALS['pll_stub_current'] = 'en';

        expect(Settings::get('tagline'))->toBe('Hello');
    });

    it('falls back to the default language when the translation is empty', function () {
        $GLOBALS['pll_stub_current'] = 'fr';
        $GLOBALS['wp_stub_options']['tagline_fr'] = '';

        expect(Settings::get('tagline'))->toBe('Hello');
    });

    it('reads the language of the admin bar in the admin, and the default one for all languages', function () {
        $GLOBALS['wp_stub_is_admin'] = true;
        $GLOBALS['pll_stub_current'] = 'fr';

        expect(Settings::language())->toBe('fr');
        expect(Settings::get('tagline'))->toBe('Bonjour');

        $GLOBALS['pll_stub_current'] = null;

        expect(Settings::language())->toBeNull();
        expect(Settings::get('tagline'))->toBe('Hello');
    });

    it('reads the one value on a site with one language', function () {
        $GLOBALS['pll_stub_languages'] = [];
        $GLOBALS['pll_stub_current'] = 'fr';

        expect(Settings::get('tagline'))->toBe('Hello');
    });

    it('knows the option of a translation, so its change purges the page cache', function () {
        expect(Settings::has('tagline_fr'))->toBeTrue();
        expect(Settings::has('phone_fr'))->toBeFalse();
    });
});

describe('Settings, translatable settings for a machine translation', function () {
    it('lists the translatable settings only', function () {
        expect(array_keys(Settings::translatable()))->toBe(['tagline']);
    });

    it('reads the value of the default language, whatever the current language', function () {
        $GLOBALS['pll_stub_current'] = 'fr';

        expect(Settings::source('tagline'))->toBe('Hello');
    });

    it('reads the declared default of a setting that was never saved', function () {
        Settings::declare(['motto' => Setting::string(default: 'Keep going', translatable: true)]);

        expect(Settings::source('motto'))->toBe('Keep going');
    });

    it('reads a value that is not text as an empty text', function () {
        $GLOBALS['wp_stub_options']['tagline'] = ['a'];

        expect(Settings::source('tagline'))->toBe('');
    });

    it('stores the translation in the option of the language', function () {
        expect(Settings::store('tagline', 'de', 'Hallo'))->toBeTrue();
        expect($GLOBALS['wp_stub_options']['tagline_de'])->toBe('Hallo');
        expect($GLOBALS['wp_stub_options']['tagline'])->toBe('Hello');
    });

    it('runs the sanitiser of the setting on the translation it stores', function () {
        add_filter('sanitize_option_tagline_de', static fn(mixed $value): string => strtoupper((string) $value));

        expect(Settings::store('tagline', 'de', 'Hallo'))->toBeTrue();
        expect($GLOBALS['wp_stub_options']['tagline_de'])->toBe('HALLO');
    });

    it('does not store the translation of a setting that is not translatable', function () {
        expect(Settings::store('phone', 'de', '0304'))->toBeFalse();
        expect(Settings::store('unknown', 'de', 'x'))->toBeFalse();
        expect($GLOBALS['wp_stub_options'])->not->toHaveKey('phone_de');
    });
});
