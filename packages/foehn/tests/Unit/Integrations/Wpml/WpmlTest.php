<?php

declare(strict_types=1);

use Studiometa\Foehn\Contracts\Multilingual;
use Studiometa\Foehn\Integrations\Polylang\Polylang;
use Studiometa\Foehn\Integrations\Wpml\Wpml;

use function Studiometa\Foehn\multilingual;

beforeEach(function () {
    wp_stub_reset();
    wpml_stub_install();
    $GLOBALS['wpml_stub_languages'] = ['en' => 'English', 'fr' => 'Français'];
    $this->wpml = new Wpml();
});

describe('Wpml', function () {
    it('is the multilingual adapter when WPML has languages', function () {
        expect(multilingual())->toBeInstanceOf(Wpml::class);
        expect(multilingual())->toBeInstanceOf(Multilingual::class);
    });

    it('is off without a language, or without WPML', function () {
        $GLOBALS['wpml_stub_languages'] = [];

        expect(Wpml::isActive())->toBeFalse();
        expect(multilingual())->toBeNull();

        wp_stub_reset();

        expect(Wpml::isActive())->toBeFalse();
    });

    it('leaves the place to Polylang when Polylang has languages', function () {
        $GLOBALS['pll_stub_languages'] = ['en' => 'English'];

        expect(multilingual())->toBeInstanceOf(Polylang::class);
    });

    it('gives the languages as code => native name, and the default one', function () {
        expect($this->wpml->languages())->toBe(['en' => 'English', 'fr' => 'Français']);
        expect($this->wpml->defaultLanguage())->toBe('en');
    });

    it('gives the current language', function () {
        expect($this->wpml->currentLanguage())->toBe('en');

        $GLOBALS['wpml_stub_current'] = 'fr';

        expect($this->wpml->currentLanguage())->toBe('fr');
    });

    it('gives no admin language when all languages are selected, and the default as current', function () {
        $GLOBALS['wpml_stub_current'] = 'all';

        expect($this->wpml->adminLanguage())->toBeNull();
        expect($this->wpml->currentLanguage())->toBe('en');

        $GLOBALS['wpml_stub_current'] = 'fr';

        expect($this->wpml->adminLanguage())->toBe('fr');
    });

    it('tells whether WPML translates a post type or a taxonomy', function () {
        $GLOBALS['wpml_stub_untranslated_post_types'] = ['place'];
        $GLOBALS['wpml_stub_untranslated_taxonomies'] = ['place_type'];

        expect($this->wpml->isTranslatedPostType('post'))->toBeTrue();
        expect($this->wpml->isTranslatedPostType('place'))->toBeFalse();
        expect($this->wpml->isTranslatedTaxonomy('category'))->toBeTrue();
        expect($this->wpml->isTranslatedTaxonomy('place_type'))->toBeFalse();
    });

    it('gives the language of a post, whatever its status, and of a term by its term_taxonomy_id', function () {
        $draft = new WP_Post();
        $draft->ID = 13;
        $draft->post_type = 'post';
        $draft->post_status = 'draft';
        $GLOBALS['wpml_stub_post_translations'][13] = ['en' => 10, 'fr' => 13];
        $GLOBALS['wpml_stub_term_translations'][6] = ['en' => 5, 'fr' => 6];
        $GLOBALS['wpml_stub_term_taxonomy_ids'][16] = 6;
        $term = new WP_Term();
        $term->term_id = 6;
        $term->term_taxonomy_id = 16;
        $term->taxonomy = 'category';
        $untranslated = new WP_Post();
        $untranslated->ID = 20;
        $untranslated->post_type = 'post';

        expect($this->wpml->language($draft))->toBe('fr');
        expect($this->wpml->language($term))->toBe('fr');
        expect($this->wpml->language($untranslated))->toBeNull();
    });

    it('gives no language and no translation to an object of a type that WPML does not translate', function () {
        $GLOBALS['wpml_stub_untranslated_post_types'] = ['place'];
        $GLOBALS['wpml_stub_post_translations'][30] = ['en' => 30];
        $place = new WP_Post();
        $place->ID = 30;
        $place->post_type = 'place';

        expect($this->wpml->language($place))->toBeNull();
        expect($this->wpml->translations($place))->toBe([]);
    });

    it('gives the published translations of a post', function () {
        $draft = new WP_Post();
        $draft->ID = 13;
        $draft->post_status = 'draft';
        $GLOBALS['wp_stub_posts'][13] = $draft;
        $GLOBALS['wpml_stub_languages']['de'] = 'Deutsch';
        $GLOBALS['wpml_stub_post_translations'][10] = ['en' => 10, 'fr' => 11, 'de' => 13];
        $post = new WP_Post();
        $post->ID = 10;
        $post->post_type = 'post';

        expect($this->wpml->translations($post))->toBe(['en' => 10, 'fr' => 11]);
    });

    it('gives the translations of a post whatever their status', function () {
        $draft = new WP_Post();
        $draft->ID = 13;
        $draft->post_status = 'draft';
        $GLOBALS['wp_stub_posts'][13] = $draft;
        $GLOBALS['wpml_stub_post_translations'][10] = ['en' => 10, 'fr' => 13];
        $post = new WP_Post();
        $post->ID = 10;
        $post->post_type = 'post';

        expect($this->wpml->allTranslations($post))->toBe(['en' => 10, 'fr' => 13]);
        expect($this->wpml->translations($post))->toBe(['en' => 10]);
    });

    it('gives the translations of a term', function () {
        $GLOBALS['wpml_stub_term_translations'][5] = ['en' => 5, 'fr' => 6];
        $term = new WP_Term();
        $term->term_id = 5;
        $term->term_taxonomy_id = 5;
        $term->taxonomy = 'category';

        expect($this->wpml->translations($term))->toBe(['en' => 5, 'fr' => 6]);
    });

    it('gives the home page of a language from the home option, not from home_url()', function () {
        $GLOBALS['wp_stub_options']['home'] = 'http://example.com';
        // WPML adds the current language to home_url(): the adapter must not start from it.
        $GLOBALS['wp_stub_home_url'] = 'http://example.com/fr';

        expect($this->wpml->url('fr'))->toBe('http://example.com/fr/');
        expect($this->wpml->url('en'))->toBe('http://example.com/');
    });

    it('reads every language of a query with all', function () {
        expect($this->wpml->queryLanguage(null))->toBe('all');
        expect($this->wpml->queryLanguage('fr'))->toBe('fr');
    });

    it('runs a callback in a language, and gives the language back after it, also on an error', function () {
        $switches = static fn(): array => array_values(array_map(
            static fn(array $call): mixed => $call['args']['args'][0] ?? null,
            array_filter(
                $GLOBALS['wp_stub_calls'],
                static fn(array $call): bool => (
                    $call['function'] === 'do_action'
                    && $call['args']['hook'] === 'wpml_switch_language'
                ),
            ),
        ));

        expect($this->wpml->inLanguage('fr', static fn(): string => 'bonjour'))->toBe('bonjour');
        expect($switches())->toBe(['fr', null]);

        expect(fn() => $this->wpml->inLanguage('de', static fn() => throw new RuntimeException('broken')))
            ->toThrow(RuntimeException::class);
        expect($switches())->toBe(['fr', null, 'de', null]);
    });

    it('gives the switcher of WPML, the home page for a language without a translation', function () {
        $GLOBALS['wpml_stub_current'] = 'fr';
        $GLOBALS['wpml_stub_switcher_urls'] = ['fr' => 'http://example.com/fr/projects/'];

        expect($this->wpml->switcher())->toBe([
            [
                'code' => 'en',
                'name' => 'English',
                'url' => 'http://example.com/',
                'current' => false,
                'translated' => false,
            ],
            [
                'code' => 'fr',
                'name' => 'Français',
                'url' => 'http://example.com/fr/projects/',
                'current' => true,
                'translated' => true,
            ],
        ]);
    });

    it('gives the switcher to the languages() helper', function () {
        $GLOBALS['wpml_stub_switcher_urls'] = [
            'en' => 'http://example.com/about/',
            'fr' => 'http://example.com/fr/a-propos/',
        ];

        expect(array_column(\Studiometa\Foehn\languages(), 'url', 'code'))->toBe([
            'en' => 'http://example.com/about/',
            'fr' => 'http://example.com/fr/a-propos/',
        ]);
    });
});
