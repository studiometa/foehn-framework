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

it('accepts a tag of emphasis that the translator cut or joined', function (string $source, string $translation) {
    expect($this->validator->isValid($source, $translation))->toBeTrue();
})->with([
    'cut in two' => ['Un <strong>grand livre rouge</strong>', 'A <strong>big</strong> red <strong>book</strong>'],
    'joined' => ['<em>Un</em> <em>livre</em>', '<em>A book</em>'],
]);

it('rejects a tag of emphasis that the translator cut and did not close', function () {
    expect($this->validator->problem('<b>A</b>', '<b>a</b> </b><b>'))->toBe('the HTML tags differ');
});

it('rejects a link that the translator cut in two', function () {
    expect($this->validator->problem('<a href="#">A b</a>', '<a href="#">a</a> <a href="#">b</a>'))
        ->toBe('the HTML tags differ');
});

it('rejects a translation that lost all the words', function () {
    expect($this->validator->problem('Winners %s', '%s'))->toBe('the words are lost');
    expect($this->validator->problem('<b>Winners</b> %d', '<b></b> %d'))->toBe('the words are lost');
});

it('accepts a translation that left out an article', function () {
    expect($this->validator->isValid('Le %s', '%s'))->toBeTrue();
});

it('rejects an empty translation', function () {
    expect($this->validator->problem('Hello', '  '))->toBe('the translation is empty');
});
