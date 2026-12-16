<?php

declare(strict_types=1);

use Studiometa\Foehn\Acf\FieldTranslation;
use Studiometa\Foehn\Translations\TranslationMode;
use Tests\Fixtures\AcfTranslatedFieldGroupFixture;

/**
 * @param list<array<string, mixed>> $fields
 *
 * @return array<string, string|null>
 */
function translationOf(array $fields, string $prefix = ''): array
{
    $modes = [];

    foreach ($fields as $field) {
        $modes[$prefix . $field['name']] = $field['translation'] ?? null;

        foreach ($field['sub_fields'] ?? [] as $sub) {
            $modes += translationOf([$sub], $prefix . $field['name'] . '.');
        }

        foreach ($field['layouts'] ?? [] as $layout) {
            $modes += translationOf($layout['sub_fields'], $prefix . $field['name'] . '.');
        }
    }

    return $modes;
}

describe('FieldTranslation', function () {
    it('changes the enum to its string, in groups, repeaters and layouts', function () {
        $config = FieldTranslation::apply(AcfTranslatedFieldGroupFixture::fields()->build(), TranslationMode::Copy);

        expect(translationOf($config['fields']))->toMatchArray([
            'title' => 'translate',
            'photo' => 'copy',
            'code' => 'ignore',
            // Not a mode: the default of the group.
            'unknown' => 'copy',
            'credits' => 'translate',
            // The group is the default of its sub fields.
            'credits.author' => 'translate',
            'credits.role' => 'copy-once',
            'faq.question' => 'translate',
            // A sub field of a repeater has the default of the field group, not the mode of the repeater.
            'faq.answer' => 'copy',
            'sections' => 'translate-once',
            'sections.quote' => 'translate',
            'sections.body' => 'copy',
        ]);
    });

    it('gives no mode to the field that declares none when the field group has no default', function () {
        $config = FieldTranslation::apply(AcfTranslatedFieldGroupFixture::fields()->build());
        $modes = translationOf($config['fields']);

        expect($modes['photo'])->toBeNull();
        expect($modes['unknown'])->toBeNull();
        expect($modes['title'])->toBe('translate');
        expect($modes['faq.answer'])->toBeNull();
    });

    it('gives no mode to a field that stores nothing', function () {
        $config = FieldTranslation::apply(
            ['fields' => [['name' => 'content', 'type' => 'tab', 'translation' => 'translate']]],
            TranslationMode::Translate,
        );

        expect($config['fields'][0])->not->toHaveKey('translation');
    });

    it('leaves a config with no fields as it is', function () {
        expect(FieldTranslation::apply(['title' => 'Group']))->toBe(['title' => 'Group']);
        expect(FieldTranslation::apply(['fields' => [['x'], ['name' => 'a', 'type' => 'text']]]))->toBe([
            'fields' => [['x'], ['name' => 'a', 'type' => 'text']],
        ]);
    });
});
