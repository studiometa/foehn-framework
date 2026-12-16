<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Validation\TranslationValidator;

beforeEach(function () {
    $this->validator = new TranslationValidator();
});

it('lists the placeholders of a text', function () {
    expect(TranslationValidator::placeholders('%s of %d, %1$s, 100%%, {name} and %05.2f'))->toBe(
        ['%%', '%05.2f', '%1$s', '%d', '%s', '{name}'],
    );
    expect(TranslationValidator::placeholders('100% sure, 50 % off'))->toBe([]);
});

it('lists the tags of a text, with the closing tags', function () {
    expect(TranslationValidator::tags('<p>Hi <A href="#">you</A><br /></p>'))->toBe(['/a', '/p', 'a', 'br', 'p']);
});

it('accepts a translation that moves its placeholders and its tags', function () {
    expect($this->validator->isValid('Edition of %1$d, on %2$s paper', 'Édition de %1$d, sur papier %2$s'))->toBeTrue();
    expect($this->validator->isValid('Hello <b>%s</b>', '<b>%s</b>, bonjour'))->toBeTrue();
    expect($this->validator->isValid('Hello {name}', 'Bonjour {name}'))->toBeTrue();
});

it('rejects a translation that changes a placeholder', function (string $source, string $translation) {
    expect($this->validator->problem($source, $translation))->toBe('the placeholders differ');
})->with([
    'lost' => ['Hello %s', 'Bonjour'],
    'added' => ['Hello', 'Bonjour %s'],
    'other type' => ['%d items', '%s articles'],
    'numbered' => ['%1$s of %2$s', '%s sur %s'],
    'named' => ['Hello {name}', 'Bonjour {nom}'],
    'doubled' => ['%s', '%s %s'],
    'percent' => ['100%%', '100%'],
]);

it('rejects a translation that changes a tag', function (string $source, string $translation) {
    expect($this->validator->problem($source, $translation))->toBe('the HTML tags differ');
})->with([
    'lost' => ['Hello <b>you</b>', 'Bonjour vous'],
    'unclosed' => ['Hello <b>you</b>', 'Bonjour <b>vous'],
    'other tag' => ['<em>Hi</em>', '<i>Salut</i>'],
]);

it('rejects an empty translation', function () {
    expect($this->validator->problem('Hello', '  '))->toBe('the translation is empty');
});
