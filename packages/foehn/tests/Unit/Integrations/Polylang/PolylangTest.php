<?php

declare(strict_types=1);

use Studiometa\Foehn\Contracts\Multilingual;
use Studiometa\Foehn\Contracts\MultilingualWriter;
use Studiometa\Foehn\Integrations\Polylang\Polylang;

use function Studiometa\Foehn\multilingual;
use function Studiometa\Foehn\multilingualWriter;

function pllTerm(int $id): WP_Term
{
    $term = new WP_Term();
    $term->term_id = $id;

    return $term;
}

beforeEach(function () {
    wp_stub_reset();
    $GLOBALS['pll_stub_languages'] = ['en' => 'English', 'fr' => 'Français'];
    $this->polylang = new Polylang();
});

describe('Polylang', function () {
    it('is the multilingual adapter when Polylang has languages', function () {
        expect(multilingual())->toBeInstanceOf(Polylang::class);
        expect(multilingual())->toBeInstanceOf(Multilingual::class);
    });

    it('is off without a language', function () {
        $GLOBALS['pll_stub_languages'] = [];

        expect(Polylang::isActive())->toBeFalse();
        expect(multilingual())->toBeNull();
    });

    it('gives the languages as code => name, and the default one', function () {
        expect($this->polylang->languages())->toBe(['en' => 'English', 'fr' => 'Français']);
        expect($this->polylang->defaultLanguage())->toBe('en');
    });

    it('gives the current language, and the default one before Polylang has found it', function () {
        expect($this->polylang->currentLanguage())->toBe('en');

        $GLOBALS['pll_stub_current'] = 'fr';

        expect($this->polylang->currentLanguage())->toBe('fr');
    });

    it('gives no admin language when all languages are selected', function () {
        expect($this->polylang->adminLanguage())->toBeNull();

        $GLOBALS['pll_stub_current'] = 'fr';

        expect($this->polylang->adminLanguage())->toBe('fr');
    });

    it('gives the published translations of a post', function () {
        $draft = new WP_Post();
        $draft->ID = 13;
        $draft->post_status = 'draft';
        $GLOBALS['wp_stub_posts'][13] = $draft;
        $GLOBALS['pll_stub_post_translations'][10] = ['en' => 10, 'fr' => 11, 'de' => 13];
        $post = new WP_Post();
        $post->ID = 10;

        expect($this->polylang->translations($post))->toBe(['en' => 10, 'fr' => 11]);
    });

    it('gives the translations of a post whatever their status', function () {
        $draft = new WP_Post();
        $draft->ID = 13;
        $draft->post_status = 'draft';
        $GLOBALS['wp_stub_posts'][13] = $draft;
        $GLOBALS['pll_stub_post_translations'][10] = ['en' => '10', 'fr' => 11, 'de' => 13];
        $post = new WP_Post();
        $post->ID = 10;

        expect($this->polylang->allTranslations($post))->toBe(['en' => 10, 'fr' => 11, 'de' => 13]);
    });

    it('copies a post to its translation with the synchronization of Polylang', function () {
        $copies = [];
        $copier = new class($copies) {
            public function __construct(private array &$copies) {}

            public function copy(int $from, int $to, string $lang): void
            {
                $this->copies[] = ['copy', $from, $to, $lang];
            }
        };
        $GLOBALS['polylang'] = (object) [
            'sync' => (object) ['taxonomies' => $copier, 'post_metas' => $copier],
            'options' => ['sync' => ['post_meta']],
        ];
        $from = new WP_Post();
        $from->ID = 10;
        $to = new WP_Post();
        $to->ID = 11;

        $this->polylang->copyPost($from, $to, 'fr');

        expect($copies)->toHaveCount(2);
        expect($copies[0])->toBe(['copy', 10, 11, 'fr']);
        expect(wp_stub_get_calls('wp_update_post'))->toBe([]);

        unset($GLOBALS['polylang']);
    });

    it('copies the date of a post only when Polylang synchronizes it', function () {
        $copier = new class {
            public function copy(int $from, int $to, string $lang): void {}
        };
        $GLOBALS['polylang'] = (object) [
            'sync' => (object) ['taxonomies' => $copier, 'post_metas' => $copier],
            'options' => ['sync' => ['post_date']],
        ];
        $from = new WP_Post();
        $from->ID = 10;
        $from->post_date = '2020-01-02 03:04:05';
        $from->post_date_gmt = '2020-01-02 02:04:05';
        $to = new WP_Post();
        $to->ID = 11;

        $this->polylang->copyPost($from, $to, 'fr');

        expect(wp_stub_get_calls('wp_update_post')[0]['args']['postarr'])->toBe([
            'ID' => 11,
            'post_date' => '2020-01-02 03:04:05',
            'post_date_gmt' => '2020-01-02 02:04:05',
            'edit_date' => true,
        ]);

        unset($GLOBALS['polylang']);
    });

    it('copies nothing when Polylang has no synchronization', function () {
        unset($GLOBALS['polylang']);
        $post = new WP_Post();

        $this->polylang->copyPost($post, $post, 'fr');
        $GLOBALS['polylang'] = (object) [];
        $this->polylang->copyPost($post, $post, 'fr');

        expect(wp_stub_get_calls('wp_update_post'))->toBe([]);

        unset($GLOBALS['polylang']);
    });

    it('assigns the translated terms of a post to a translation that has none in a taxonomy', function () {
        $from = new WP_Post();
        $from->ID = 10;
        $to = new WP_Post();
        $to->ID = 11;
        $fr = new WP_Term();
        $fr->term_id = 6;
        $en = pllTerm(...);
        $GLOBALS['wp_stub_post_taxonomies'][10] = ['genre', 'secret', 'tag', 'plain'];
        $GLOBALS['pll_stub_untranslated_taxonomies'] = ['secret'];
        $GLOBALS['wp_stub_post_terms'][10] = [
            'genre' => [$en(5), $en(7)],
            'tag' => [$en(8)],
            'plain' => [$en(9)],
        ];
        // The translation has a tag already, so the plugin keeps it.
        $GLOBALS['wp_stub_post_terms'][11] = ['tag' => [$fr]];
        $GLOBALS['pll_stub_term_translations'][5] = ['en' => 5, 'fr' => 6];
        $GLOBALS['pll_stub_term_translations'][7] = ['en' => 7];

        expect($this->polylang->copyMissingTerms($from, $to, 'fr'))->toBeTrue();

        $calls = wp_stub_get_calls('wp_set_object_terms');

        expect($calls)->toHaveCount(1);
        expect($calls[0]['args'])->toBe(['post' => 11, 'terms' => [6], 'taxonomy' => 'genre']);
    });

    it('gives the translation the terms of the taxonomies that are not translated', function () {
        $from = new WP_Post();
        $from->ID = 10;
        $to = new WP_Post();
        $to->ID = 11;
        $GLOBALS['wp_stub_post_taxonomies'][10] = ['venue', 'language'];
        $GLOBALS['wp_stub_post_terms'][10] = ['venue' => [pllTerm(8)], 'language' => [pllTerm(2)]];
        $GLOBALS['pll_stub_untranslated_taxonomies'] = ['venue'];

        expect($this->polylang->copyMissingTerms($from, $to, 'fr'))->toBeTrue();
        expect(wp_stub_get_calls('wp_set_object_terms'))->toHaveCount(1);
        expect(wp_stub_get_calls('wp_set_object_terms')[0]['args'])->toBe(['post' => 11, 'terms' => [8], 'taxonomy' => 'venue']);
    });

    it('assigns no term when there is nothing to assign', function () {
        $from = new WP_Post();
        $from->ID = 10;
        $GLOBALS['wp_stub_post_taxonomies'][10] = ['genre'];
        $GLOBALS['wp_stub_post_terms'][10] = ['genre' => [pllTerm(5)]];

        expect($this->polylang->copyMissingTerms($from, $from, 'fr'))->toBeFalse();
        expect(wp_stub_get_calls('wp_set_object_terms'))->toBe([]);

        $GLOBALS['wp_stub_post_terms'] = [];

        expect($this->polylang->copyMissingTerms($from, $from, 'fr'))->toBeFalse();
    });

    it('adds a term in a language, and gives its id or the error', function () {
        $GLOBALS['pll_stub_insert_term'] = 42;

        expect($this->polylang->insertTerm('Gardens', 'genre', 'fr', ['parent' => 3]))->toBe(42);
        expect(wp_stub_get_calls('pll_insert_term')[0]['args'])->toBe([
            'term' => 'Gardens',
            'taxonomy' => 'genre',
            'language' => 'fr',
            'args' => ['parent' => 3],
        ]);

        $error = new WP_Error('bad', 'No.');
        $GLOBALS['pll_stub_insert_term'] = $error;

        expect($this->polylang->insertTerm('Gardens', 'genre', 'fr'))->toBe($error);
    });

    it('copies the meta of a term as Polylang does', function () {
        $copies = [];
        $copier = new class($copies) {
            public function __construct(
                private array &$copies,
            ) {}

            public function copy(int $from, int $to, string $lang): void
            {
                $this->copies[] = [$from, $to, $lang];
            }
        };
        $GLOBALS['polylang'] = (object) ['sync' => (object) ['term_metas' => $copier]];
        $from = new WP_Term();
        $from->term_id = 5;
        $to = new WP_Term();
        $to->term_id = 6;

        $this->polylang->copyTerm($from, $to, 'fr');

        expect($copies)->toBe([[5, 6, 'fr']]);

        unset($GLOBALS['polylang']);
    });

    it('copies no term meta when Polylang has no synchronization', function () {
        unset($GLOBALS['polylang']);
        $term = new WP_Term();

        $this->polylang->copyTerm($term, $term, 'fr');
        $GLOBALS['polylang'] = (object) [];
        $this->polylang->copyTerm($term, $term, 'fr');

        expect(true)->toBeTrue();

        unset($GLOBALS['polylang']);
    });

    it('gives every translation of a term, whatever its status', function () {
        $GLOBALS['pll_stub_term_translations'][5] = ['en' => 5, 'fr' => 6];
        $term = new WP_Term();
        $term->term_id = 5;

        expect($this->polylang->allTranslations($term))->toBe(['en' => 5, 'fr' => 6]);
    });

    it('is the multilingual writer when Polylang has languages', function () {
        expect(multilingualWriter())->toBeInstanceOf(MultilingualWriter::class);

        $GLOBALS['pll_stub_languages'] = [];

        expect(multilingualWriter())->toBeNull();
    });

    it('sets the language of a post or a term', function () {
        $post = new WP_Post();
        $post->ID = 10;
        $term = new WP_Term();
        $term->term_id = 5;

        $this->polylang->setLanguage($post, 'fr');
        $this->polylang->setLanguage($term, 'de');

        expect(wp_stub_get_calls('pll_set_post_language')[0]['args'])->toBe(['post_id' => 10, 'lang' => 'fr']);
        expect(wp_stub_get_calls('pll_set_term_language')[0]['args'])->toBe(['term_id' => 5, 'lang' => 'de']);
    });

    it('links posts or terms as translations', function () {
        $this->polylang->linkTranslations(['en' => 10, 'fr' => 11], 'post');
        $this->polylang->linkTranslations(['en' => 5, 'fr' => 6], 'term');

        expect(wp_stub_get_calls('pll_save_post_translations')[0]['args']['arr'])->toBe(['en' => 10, 'fr' => 11]);
        expect(wp_stub_get_calls('pll_save_term_translations')[0]['args']['arr'])->toBe(['en' => 5, 'fr' => 6]);    });

    it('tells whether Polylang translates a post type', function () {
        $GLOBALS['pll_stub_untranslated_post_types'] = ['place'];

        expect($this->polylang->isTranslatedPostType('post'))->toBeTrue();
        expect($this->polylang->isTranslatedPostType('place'))->toBeFalse();
    });

    it('tells whether Polylang translates a taxonomy', function () {
        $GLOBALS['pll_stub_untranslated_taxonomies'] = ['place_type'];

        expect($this->polylang->isTranslatedTaxonomy('category'))->toBeTrue();
        expect($this->polylang->isTranslatedTaxonomy('place_type'))->toBeFalse();
    });

    it('gives the language of a post or a term, whatever its status', function () {
        $draft = new WP_Post();
        $draft->ID = 13;
        $draft->post_status = 'draft';
        $GLOBALS['wp_stub_posts'][13] = $draft;
        $GLOBALS['pll_stub_post_translations'][13] = ['en' => 10, 'fr' => 13];
        $GLOBALS['pll_stub_term_translations'][6] = ['en' => 5, 'fr' => 6];
        $term = new WP_Term();
        $term->term_id = 6;
        $untranslated = new WP_Post();
        $untranslated->ID = 20;

        expect($this->polylang->language($draft))->toBe('fr');
        expect($this->polylang->language($term))->toBe('fr');
        expect($this->polylang->language($untranslated))->toBeNull();
    });

    it('gives the translations of a term', function () {
        $GLOBALS['pll_stub_term_translations'][5] = ['en' => 5, 'fr' => 6];
        $term = new WP_Term();
        $term->term_id = 5;

        expect($this->polylang->translations($term))->toBe(['en' => 5, 'fr' => 6]);
    });

it('gives the menu that Polylang stores for a location and a language', function () {
        $GLOBALS['polylang'] = (object) ['options' => ['nav_menus' => ['theme' => ['header' => ['fr' => 12, 'en' => '11']]]]];

        expect($this->polylang->menu('header', 'fr'))->toBe(12);
        expect($this->polylang->menu('header', 'en'))->toBe(11);
        expect($this->polylang->menu('header', 'de'))->toBe(0);
        expect($this->polylang->menu('footer', 'fr'))->toBe(0);

        unset($GLOBALS['polylang']);
    });

    it('gives the menu of WordPress for the default language until Polylang stores one', function () {
        $GLOBALS['wp_stub_nav_menu_locations'] = ['header' => 7, 'footer' => 'x'];

        expect($this->polylang->menu('header', 'en'))->toBe(7);
        expect($this->polylang->menu('footer', 'en'))->toBe(0);
        expect($this->polylang->menu('legal', 'en'))->toBe(0);
        expect($this->polylang->menu('header', 'fr'))->toBe(0);
    });

    it('reads no stored menu when the option is not an array', function () {
        $GLOBALS['polylang'] = (object) ['options' => ['nav_menus' => 'broken']];

        expect($this->polylang->menu('header', 'fr'))->toBe(0);

        unset($GLOBALS['polylang']);
    });

    it('stores the menu of a location in the Polylang options and saves them', function () {
        $options = new class {
            public array $values = ['nav_menus' => ['theme' => ['header' => ['en' => 11]]]];

            public int $saved = 0;

            public function get(string $key): mixed
            {
                return $this->values[$key];
            }

            public function set(string $key, mixed $value): WP_Error
            {
                $this->values[$key] = $value;

                return new WP_Error();
            }

            public function save(): bool
            {
                $this->saved++;

                return true;
            }
        };
        $GLOBALS['polylang'] = (object) ['options' => $options];

        expect($this->polylang->setMenu('header', 'fr', 12))->toBeTrue();
        expect($options->values['nav_menus'])->toBe(['theme' => ['header' => ['en' => 11, 'fr' => 12]]]);
        expect($options->saved)->toBe(1);

        $options->values['nav_menus'] = 'broken';

        expect($this->polylang->setMenu('footer', 'fr', 13))->toBeTrue();
        expect($options->values['nav_menus'])->toBe(['theme' => ['footer' => ['fr' => 13]]]);

        unset($GLOBALS['polylang']);
    });

    it('does not store a menu that Polylang refuses', function () {
        $options = new class {
            public function get(string $key): mixed
            {
                return [];
            }

            public function set(string $key, mixed $value): WP_Error
            {
                return new WP_Error('pll_invalid', 'No.');
            }

            public function save(): bool
            {
                return false;
            }
        };
        $GLOBALS['polylang'] = (object) ['options' => $options];

        expect($this->polylang->setMenu('header', 'fr', 12))->toBeFalse();

        unset($GLOBALS['polylang']);
    });

    it('stores no menu without the options of Polylang', function () {
        unset($GLOBALS['polylang']);

        expect($this->polylang->setMenu('header', 'fr', 12))->toBeFalse();
    });

    it('gives a URL in another language with the links model of Polylang', function () {
        $model = new class {
            public function get_language(string $code): ?object
            {
                return $code === 'fr' ? (object) ['slug' => 'fr'] : null;
            }
        };
        $links = new class {
            public string $answer = 'http://example.com/fr/projects/';

            public function switch_language_in_link(string $url, object $language): string
            {
                return $this->answer;
            }
        };
        $GLOBALS['polylang'] = (object) ['model' => $model, 'links_model' => $links];

        expect($this->polylang->urlIn('http://example.com/projects/', 'fr'))->toBe('http://example.com/fr/projects/');
        expect($this->polylang->urlIn('http://example.com/projects/', 'de'))->toBe('http://example.com/projects/');

        $links->answer = '';

        expect($this->polylang->urlIn('http://example.com/projects/', 'fr'))->toBe('http://example.com/projects/');

        unset($GLOBALS['polylang']);
        expect($this->polylang->urlIn('http://example.com/projects/', 'fr'))->toBe('http://example.com/projects/');
    });

    it('gives the home page of a language', function () {
        expect($this->polylang->url('fr'))->toBe('http://example.com/fr/');
        expect($this->polylang->url('en'))->toBe('http://example.com/');
    });

    it('gives the switcher of Polylang, the home page for a language without a translation', function () {
        $GLOBALS['pll_stub_current'] = 'fr';
        $GLOBALS['pll_stub_switcher_urls'] = ['fr' => 'http://example.com/fr/projects/'];

        expect($this->polylang->switcher())->toBe([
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
});
