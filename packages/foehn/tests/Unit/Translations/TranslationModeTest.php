<?php

declare(strict_types=1);

use Studiometa\Foehn\Translations\TranslationMode;

describe('TranslationMode', function () {
    it('has the values of the actions of wpml-config.xml, and translate-once', function () {
        expect(array_map(static fn(TranslationMode $mode): string => $mode->value, TranslationMode::cases()))->toBe([
            'translate',
            'copy',
            'copy-once',
            'ignore',
            'translate-once',
        ]);
    });

    it('maps translate-once to the copy-once action, and each other mode to itself', function () {
        expect(TranslationMode::TranslateOnce->wpmlAction())->toBe('copy-once');
        expect(TranslationMode::Translate->wpmlAction())->toBe('translate');
        expect(TranslationMode::Copy->wpmlAction())->toBe('copy');
        expect(TranslationMode::CopyOnce->wpmlAction())->toBe('copy-once');
        expect(TranslationMode::Ignore->wpmlAction())->toBe('ignore');
    });

    it('says which modes translate the text', function () {
        expect(TranslationMode::Translate->translatesText())->toBeTrue();
        expect(TranslationMode::TranslateOnce->translatesText())->toBeTrue();
        expect(TranslationMode::Copy->translatesText())->toBeFalse();
        expect(TranslationMode::CopyOnce->translatesText())->toBeFalse();
        expect(TranslationMode::Ignore->translatesText())->toBeFalse();
    });

    it('says which modes the translation owns after it is created', function () {
        expect(TranslationMode::TranslateOnce->isOnce())->toBeTrue();
        expect(TranslationMode::CopyOnce->isOnce())->toBeTrue();
        expect(TranslationMode::Translate->isOnce())->toBeFalse();
        expect(TranslationMode::Copy->isOnce())->toBeFalse();
    });

    it('reads a setting as the enum or as its value', function () {
        expect(TranslationMode::fromSetting(TranslationMode::Copy))->toBe(TranslationMode::Copy);
        expect(TranslationMode::fromSetting('translate-once'))->toBe(TranslationMode::TranslateOnce);
        expect(TranslationMode::fromSetting('unknown'))->toBeNull();
        expect(TranslationMode::fromSetting(2))->toBeNull();
        expect(TranslationMode::fromSetting(null))->toBeNull();
    });

    it('reads the WPML preference of an ACF field', function () {
        expect(TranslationMode::fromWpmlPreference(0))->toBe(TranslationMode::Ignore);
        expect(TranslationMode::fromWpmlPreference('1'))->toBe(TranslationMode::Copy);
        expect(TranslationMode::fromWpmlPreference(2))->toBe(TranslationMode::Translate);
        expect(TranslationMode::fromWpmlPreference('3'))->toBe(TranslationMode::CopyOnce);
        expect(TranslationMode::fromWpmlPreference(4))->toBeNull();
        expect(TranslationMode::fromWpmlPreference(null))->toBeNull();
        expect(TranslationMode::fromWpmlPreference('two'))->toBeNull();
    });
});
