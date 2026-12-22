<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Tests\Support\Declared\BrokenFields;
use Studiometa\Foehn\Translate\Tests\Support\Declared\PressFields;
use Studiometa\Foehn\Translate\Tests\Support\Declared\Project;
use Studiometa\Foehn\Translate\Wpml\DeclaredFields;
use Studiometa\Foehn\Translations\TranslationMode;

/**
 * The mode of each key, by object type and key.
 *
 * @return array<string, string|null>
 */
function modesOf(DeclaredFields $declared): array
{
    $modes = [];

    foreach ($declared->all() as $declaration) {
        $modes[$declaration->objectType . ':' . $declaration->key] = $declaration->mode?->value;
    }

    return $modes;
}

beforeEach(function () {
    wp_stub_reset();
});

describe('DeclaredFields', function () {
    it('reads the post meta and the term meta with their modes', function () {
        $modes = modesOf(declaredFields());

        expect($modes)->toMatchArray([
            'post:client' => 'translate',
            'post:year' => 'copy',
            'post:notes' => 'translate-once',
            'post:internal' => 'ignore',
            'post:subtitle' => null,
            'post:rating' => null,
            'term:colour' => 'copy',
            'term:blurb' => 'translate-once',
            'term:strapline' => 'translate',
        ]);
        // Meta of a user is not translated.
        expect($modes)->not->toHaveKey('user:last_login');
        expect($modes)->not->toHaveKey('post:last_login');
    });

    it('reads the ACF fields of a group, with the group as the default of its sub fields', function () {
        $modes = modesOf(declaredFields());

        expect($modes)->toMatchArray([
            'post:press_quote' => 'translate',
            'post:press_source' => null,
            // The group says "copy", and the link overrides it.
            'post:press_link_link' => 'translate',
            'post:press_link_style' => 'copy',
            'post:press_photo' => 'copy',
            'post:faq' => 'translate',
            'post:faq_*_question' => 'translate',
            'post:faq_*_answer' => null,
            'post:sections' => 'translate-once',
            'post:sections_*_quote' => 'translate-once',
            // A field with no mode in a structure that the translation owns is owned too, and so is a copy.
            'post:sections_*_byline' => 'copy-once',
            'post:sections_*_photo' => 'copy-once',
            // The fields of a field group on a taxonomy are term meta, and the group gives its default.
            'term:accent' => 'translate',
            'post:lead' => 'translate',
        ]);
        // An options page has no post meta, and the tab has no value.
        expect($modes)->not->toHaveKey('post:banner');
        expect($modes)->not->toHaveKey('post:Quote');
    });

    it('marks the containers, the rows and the texts of a link', function () {
        $found = [];

        foreach (declaredFields()->all() as $declaration) {
            $found[$declaration->key] = $declaration;
        }

        expect($found['faq']->container)->toBeTrue();
        expect($found['sections']->container)->toBeTrue();
        expect($found['press_quote']->container)->toBeFalse();
        expect($found['faq_*_question']->inRow())->toBeTrue();
        expect($found['faq']->inRow())->toBeFalse();
        expect($found['press_link_link']->texts)->toBe(['title']);
        expect($found['press_link_link']->type)->toBe('link');
        expect($found['press_quote']->source)->toContain(PressFields::class);
    });

    it('gives the declared meta of a post type or of a taxonomy', function () {
        $declared = declaredFields();

        expect(array_keys($declared->meta('post', 'project')))->toBe(['client', 'year', 'notes', 'internal']);
        expect($declared->meta('post', 'page'))->toBe([]);
        expect(array_keys($declared->meta('term', 'genre')))->toBe(['colour', 'blurb', 'strapline']);
        expect($declared->meta('term', 'category'))->toBe([]);
        expect($declared->meta('post', 'project')['client']->mode)->toBe(TranslationMode::Translate);
        expect($declared->meta('post', 'project')['client']->source)->toContain(Project::class);
    });

    it('warns about a field group that cannot be read, and keeps the others', function () {
        $declared = declaredFields([], [BrokenFields::class, PressFields::class]);

        expect($declared->warnings())->toHaveCount(1);
        expect($declared->warnings()[0])->toContain('cannot be read: The fields need a service.');
        expect(modesOf($declared))->toHaveKey('post:press_quote');
    });

    it('adds the declarations that a package gives with the filter', function () {
        add_filter('foehn/translation/fields', static fn(array $fields): array => [
            ...$fields,
            ['key' => 'phone', 'mode' => TranslationMode::Copy, 'type' => 'tel', 'subtype' => 'place'],
            ['key' => 'accent', 'mode' => TranslationMode::Translate, 'objectType' => 'term'],
            ['key' => 'no_mode'],
            ['mode' => TranslationMode::Copy],
            'not a field',
        ]);
        $declared = declaredFields([], []);
        $found = [];

        foreach ($declared->all() as $declaration) {
            $found[$declaration->objectType . ':' . $declaration->key] = $declaration;
        }

        expect(array_keys($found))->toBe(['post:phone', 'term:accent']);
        expect($found['post:phone']->type)->toBe('tel');
        expect($found['post:phone']->subtype)->toBe('place');
        expect($found['post:phone']->source)->toBe("the filter foehn/translation/fields, key 'phone'");
        expect(array_keys($declared->meta('post', 'place')))->toBe(['phone']);
        expect($declared->meta('post', 'project'))->toBe([]);
    });

    it('ignores a filter that gives no list', function () {
        add_filter('foehn/translation/fields', static fn(): string => 'nope');

        expect(declaredFields([], [])->all())->toBe([]);
    });

    describe('with the ACF registry', function () {
        afterEach(function () {
            unset($GLOBALS['acf_stub_groups'], $GLOBALS['acf_stub_fields']);
        });

        it('reports the fields that no class declares, with the mode that the field already has', function () {
            $GLOBALS['acf_stub_groups'] = [
                ['key' => 'group_a', 'title' => 'Landing', 'location' => [[['param' => 'page_template', 'operator' => '==', 'value' => 'landing.php']]]],
                ['key' => 'group_b', 'title' => 'Settings', 'location' => [[['param' => 'options_page', 'operator' => '==', 'value' => 'settings']]]],
            ];
            $GLOBALS['acf_stub_fields'] = [
                ['name' => 'hero_title', 'type' => 'text'],
                ['name' => 'hero_count', 'type' => 'number', 'wpml_cf_preferences' => 1],
                ['name' => 'press_quote', 'type' => 'text'],
                ['name' => 'rows', 'type' => 'repeater', 'sub_fields' => [['name' => 'label', 'type' => 'text']]],
            ];
            $declared = declaredFields([], [PressFields::class]);
            $modes = modesOf($declared);

            expect($modes)->toMatchArray([
                'post:hero_title' => null,
                'post:hero_count' => 'copy',
                'post:rows' => null,
                'post:rows_*_label' => null,
                // A class declares it: the registry does not give it again, and does not change its mode.
                'post:press_quote' => 'translate',
            ]);
            expect(count(array_filter($declared->all(), static fn($d): bool => $d->key === 'press_quote')))->toBe(1);

            $found = array_values(array_filter($declared->all(), static fn($d): bool => $d->key === 'hero_title'));

            // The group of an options page has no post meta: it is made once, for the group of the page template.
            expect($found)->toHaveCount(1);
            expect($found[0]->source)->toBe('ACF field group "Landing", field "hero_title"');
        });

        it('has no registry without ACF', function () {
            expect(declaredFields([], [])->all())->toBe([]);
        });

        it('reads the groups on a taxonomy as term meta, and the translation setting of a field', function () {
            $GLOBALS['acf_stub_groups'] = [['key' => 'group_t', 'title' => 'Term', 'location' => [[['param' => 'taxonomy', 'operator' => '==', 'value' => 'genre']]]]];
            $GLOBALS['acf_stub_fields'] = [['name' => 'accent', 'type' => 'text', 'translation' => 'translate']];

            expect(modesOf(declaredFields([], [])))->toBe(['term:accent' => 'translate']);
        });
    });

    it('has nothing when discovery has nothing', function () {
        expect(new DeclaredFields()->all())->toBe([]);
        expect(declaredFields([], [])->all())->toBe([]);
    });
});
