<?php

declare(strict_types=1);

use Studiometa\Foehn\Bergamot\Format;
use Studiometa\Foehn\Bergamot\Records;
use Studiometa\Foehn\Bergamot\TranslationException;

it('encodes a kind byte, the text and a NUL byte for each text', function () {
    expect(Records::encode(['Hello', '<p>Hi</p>'], [Format::Text, Format::Html]))->toBe("THello\0H<p>Hi</p>\0");
});

it('encodes nothing for no text', function () {
    expect(Records::encode([], []))->toBe('');
});

it('refuses a text with a NUL byte', function () {
    Records::encode(["a\0b"], [Format::Text]);
})->throws(InvalidArgumentException::class);

it('refuses a different number of texts and formats', function () {
    Records::encode(['a', 'b'], [Format::Text]);
})->throws(InvalidArgumentException::class);

it('decodes one translation for each record', function () {
    expect(Records::decode("Bonjour\0<p>Salut</p>\0", 2))->toBe(['Bonjour', '<p>Salut</p>']);
});

it('keeps an empty translation', function () {
    expect(Records::decode("\0Salut\0", 2))->toBe(['', 'Salut']);
});

it('keeps the multibyte text and the new lines', function () {
    expect(Records::decode("Été\nfrançais\0", 1))->toBe(["Été\nfrançais"]);
});

it('decodes an empty output for no text', function () {
    expect(Records::decode('', 0))->toBe([]);
});

it('fails when the number of records is not the number of texts', function () {
    Records::decode("a\0", 2);
})->throws(TranslationException::class, 'gave 1 translations for 2 texts');

it('fails when the last record has no end', function () {
    Records::decode("a\0b", 2);
})->throws(TranslationException::class, 'cut');

