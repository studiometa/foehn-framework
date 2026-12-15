<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Drivers\FakeTranslator;
use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Translate\Validation\TranslationValidator;

it('chooses HTML for a text with a tag or an entity, and text for the others', function () {
    expect(Format::of('Hello'))->toBe(Format::Text);
    expect(Format::of('1 < 2 and 3 > 2'))->toBe(Format::Text);
    expect(Format::of('Hello <strong>you</strong>'))->toBe(Format::Html);
    expect(Format::of('Cats &amp; dogs'))->toBe(Format::Html);
});

it('puts the target language before each text of the fake driver, in order', function () {
    $fake = new FakeTranslator();

    expect($fake->translate(['One', 'Two'], 'en', 'fr', Format::Text))->toBe(['[fr] One', '[fr] Two']);
    expect($fake->name())->toBe('fake');
    expect($fake->version())->toBe('1');
});

it('keeps the tags and the placeholders of a text in the fake driver', function () {
    $source = 'Hello <a href="%1$s">%2$s</a>, {name}';
    [$translation] = (new FakeTranslator())->translate([$source], 'en', 'de', Format::Html);

    expect($translation)->toBe('[de] ' . $source);
    expect((new TranslationValidator())->isValid($source, $translation))->toBeTrue();
});
