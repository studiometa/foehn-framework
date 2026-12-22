<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Content\ContentMeta;
use Studiometa\Foehn\Translate\Content\Review;
use Studiometa\Foehn\Translate\Review\ReviewAdmin;
use Studiometa\Foehn\Translate\Review\ReviewExtension;
use Studiometa\Foehn\Translate\Review\ReviewItems;
use Studiometa\Foehn\Translate\Review\Reviews;

function reviewPost(int $id, string $title, string $type = 'page'): WP_Post
{
    $post = new WP_Post();
    $post->ID = $id;
    $post->post_title = $title;
    $post->post_content = 'Body ' . $id;
    $post->post_type = $type;
    $GLOBALS['wp_stub_posts'][$id] = $post;
    $GLOBALS['pll_stub_post_translations'][$id] ??= ['en' => $id];

    return $post;
}

/**
 * The post 100, the French translation of the post 1, as Føhn wrote it. The source and the translation of Føhn.
 */
function reviewMachine(bool $edited = false, bool $outdated = false, bool $reviewed = false): WP_Post
{
    $source = reviewPost(1, 'Source');
    $french = reviewPost(100, '[fr] Source');
    $GLOBALS['pll_stub_post_translations'][1] = $GLOBALS['pll_stub_post_translations'][100] = ['en' => 1, 'fr' => 100];
    $digest = ContentMeta::digest($french->post_title, $french->post_content, $french->post_excerpt);
    $GLOBALS['wp_stub_post_meta'][100] = [
        ContentMeta::AI_TRANSLATED => '1',
        ContentMeta::DIGEST => $digest,
        ContentMeta::SOURCE_DIGEST => $outdated
            ? 'old'
            : ContentMeta::digest($source->post_title, $source->post_content, $source->post_excerpt),
    ];

    if ($reviewed) {
        $GLOBALS['wp_stub_post_meta'][100][ContentMeta::REVIEWED] = $digest;
    }

    if ($edited) {
        $french->post_title = 'Mine';
    }

    return $french;
}

function reviewTerm(int $id, string $name, string $taxonomy = 'genre'): WP_Term
{
    $term = new WP_Term();
    $term->term_id = $id;
    $term->name = $name;
    $term->description = '';
    $term->parent = 0;
    $term->taxonomy = $taxonomy;
    $GLOBALS['wp_stub_term_objects'][$id] = $term;
    $GLOBALS['pll_stub_term_translations'][$id] ??= ['en' => $id];

    return $term;
}

/**
 * The term 200, the French translation of the term 5, as Føhn wrote it.
 */
function reviewMachineTerm(bool $edited = false, bool $outdated = false, bool $reviewed = false): WP_Term
{
    $source = reviewTerm(5, 'Gardens');
    $french = reviewTerm(200, '[fr] Gardens');
    $GLOBALS['pll_stub_term_translations'][5] = $GLOBALS['pll_stub_term_translations'][200] = ['en' => 5, 'fr' => 200];
    $digest = ContentMeta::digest($french->name, $french->description, '');
    $GLOBALS['wp_stub_term_meta'][200] = [
        ContentMeta::AI_TRANSLATED => '1',
        ContentMeta::DIGEST => $digest,
        ContentMeta::SOURCE_DIGEST => $outdated ? 'old' : ContentMeta::digest($source->name, $source->description, ''),
    ];

    if ($reviewed) {
        $GLOBALS['wp_stub_term_meta'][200][ContentMeta::REVIEWED] = $digest;
    }

    if ($edited) {
        $french->name = 'Mine';
    }

    return $french;
}

function reviewOutput(callable $callback): string
{
    ob_start();
    $callback();

    return (string) ob_get_clean();
}

beforeEach(function () {
    wp_stub_reset();
    $GLOBALS['wp_stub_posts'] = [];
    $GLOBALS['wp_stub_post_meta'] = [];
    $GLOBALS['wp_stub_term_objects'] = [];
    $GLOBALS['wp_stub_term_meta'] = [];
    $GLOBALS['pll_stub_languages'] = ['en' => 'English', 'fr' => 'Français'];
    $GLOBALS['pll_stub_post_translations'] = [];
    $GLOBALS['pll_stub_term_translations'] = [];
    $GLOBALS['pll_stub_untranslated_post_types'] = [];
    $GLOBALS['pll_stub_untranslated_taxonomies'] = [];
    $GLOBALS['wp_stub_public_taxonomies'] = ['genre'];
    $GLOBALS['wp_stub_user_can'] = [];
    $GLOBALS['wp_stub_filters'] = [];
    unset($GLOBALS['wp_stub_referer'], $GLOBALS['wp_stub_is_admin'], $GLOBALS['wp_stub_post']);
    $_GET = [];

    $this->config = new TranslationConfig(languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'fake']]);
    $this->reviews = new Reviews($this->config);
    $this->admin = new ReviewAdmin($this->reviews);
});

afterEach(function () {
    $_GET = [];
});

describe('Review', function () {
    it('gives the state of a translation', function () {
        expect(Review::of(false, false, false))->toBe(Review::Machine);
        expect(Review::of(false, false, true))->toBe(Review::Reviewed);
        expect(Review::of(true, false, false))->toBe(Review::Edited);
        expect(Review::of(false, true, true))->toBe(Review::Outdated);
        expect(Review::of(true, true, false))->toBe(Review::EditedOutdated);
    });

    it('gives the states of a value of the filter', function () {
        expect(Review::filter('machine'))->toBe([Review::Machine]);
        expect(Review::filter('reviewed'))->toBe([Review::Reviewed]);
        expect(Review::filter('edited'))->toBe([Review::Edited, Review::EditedOutdated]);
        expect(Review::filter('outdated'))->toBe([Review::Outdated, Review::EditedOutdated]);
        expect(Review::filter('other'))->toBe([]);
    });

    it('tells what a person must do, and has a label', function () {
        expect(array_map(static fn(Review $state): bool => $state->needsPerson(), Review::cases()))->toBe([
            true,
            false,
            false,
            false,
            true,
        ]);
        expect(array_map(static fn(Review $state): bool => $state->isMachine(), Review::cases()))->toBe([
            true,
            false,
            false,
            true,
            false,
        ]);
        expect(array_map(static fn(Review $state): string => $state->label(), Review::cases()))->toBe([
            'Machine',
            'Reviewed',
            'Edited',
            'Outdated',
            'Edited, outdated',
        ]);
    });

    it('keeps the keys out of the meta that Polylang copies', function () {
        expect(new ContentMeta()->excludeFromPolylang([ContentMeta::REVIEW, ContentMeta::REVIEWED, 'other']))->toBe([
            'other',
        ]);
    });
});

describe('Reviews of posts', function () {
    it('reads the stored state, and nothing for a translation of a person', function () {
        reviewMachine();
        $GLOBALS['wp_stub_post_meta'][100][ContentMeta::REVIEW] = 'edited';
        reviewPost(7, 'Handmade');

        expect($this->reviews->post(100))->toBe(Review::Edited);
        expect($this->reviews->post(7))->toBeNull();
        expect($this->reviews->post(1))->toBeNull();
    });

    it('reads and stores the state of a translation that has none yet', function (
        bool $edited,
        bool $outdated,
        bool $reviewed,
        Review $expected,
    ) {
        reviewMachine($edited, $outdated, $reviewed);

        expect($this->reviews->post(100))->toBe($expected);
        expect($GLOBALS['wp_stub_post_meta'][100][ContentMeta::REVIEW])->toBe($expected->value);
    })->with([
        'machine' => [false, false, false, Review::Machine],
        'reviewed' => [false, false, true, Review::Reviewed],
        'edited' => [true, false, false, Review::Edited],
        'outdated' => [false, true, false, Review::Outdated],
        'reviewed, then the source changed' => [false, true, true, Review::Outdated],
        'edited and outdated' => [true, true, false, Review::EditedOutdated],
        'reviewed, then edited' => [true, false, true, Review::Edited],
    ]);

    it('has no state without a source, a post or a plugin', function () {
        reviewMachine();
        $GLOBALS['pll_stub_post_translations'][100] = ['fr' => 100];

        expect($this->reviews->refreshPost(100))->toBeNull();
        expect($this->reviews->refreshPost(999))->toBeNull();

        $GLOBALS['pll_stub_languages'] = [];

        expect($this->reviews->refreshPost(100))->toBeNull();
        expect($this->reviews->approvePost(100))->toBeFalse();

        $this->reviews->refreshAroundPost(reviewPost(1, 'Source'));
        $this->reviews->refreshAroundTerm(5, 'genre');

        expect($this->reviews->refreshTerm(200))->toBeNull();
        expect($this->reviews->approveTerm(200))->toBeFalse();
    });

    it('has no state for a translation of a person that has a source', function () {
        reviewMachine();
        reviewPost(7, 'Handmade');
        $GLOBALS['pll_stub_post_translations'][1] = $GLOBALS['pll_stub_post_translations'][7] = ['en' => 1, 'de' => 7];
        reviewMachineTerm();
        reviewTerm(9, 'Handmade');
        $GLOBALS['pll_stub_term_translations'][5] = $GLOBALS['pll_stub_term_translations'][9] = ['en' => 5, 'de' => 9];

        expect($this->reviews->refreshPost(7))->toBeNull();
        expect($this->reviews->approvePost(7))->toBeFalse();
        expect($this->reviews->refreshTerm(9))->toBeNull();
        expect($this->reviews->approveTerm(9))->toBeFalse();
    });

    it('marks a machine translation as reviewed, and the next edit makes it edited', function () {
        $french = reviewMachine();

        expect($this->reviews->approvePost(100))->toBeTrue();
        expect($this->reviews->post(100))->toBe(Review::Reviewed);
        expect($this->reviews->approvePost(100))->toBeFalse();

        $french->post_title = 'Mine';
        $this->reviews->refreshAroundPost($french);

        expect($GLOBALS['wp_stub_post_meta'][100][ContentMeta::REVIEW])->toBe('edited');
    });

    it('checks a translation that a person changed when its source changed since', function () {
        reviewMachine(true, true);

        expect($this->reviews->refreshPost(100))->toBe(Review::EditedOutdated);
        expect($this->reviews->approvePost(100))->toBeTrue();
        expect($this->reviews->post(100))->toBe(Review::Edited);
    });

    it('has nothing to approve for a translation that is outdated, or that a person wrote', function () {
        reviewMachine(false, true);
        reviewPost(7, 'Handmade');

        expect($this->reviews->approvePost(100))->toBeFalse();
        expect($this->reviews->approvePost(7))->toBeFalse();
        expect($this->reviews->approvePost(999))->toBeFalse();
    });

    it('reads the translations again when their source is saved', function () {
        reviewMachine();
        $GLOBALS['wp_stub_post_meta'][100][ContentMeta::REVIEW] = 'machine';
        $GLOBALS['wp_stub_posts'][1]->post_title = 'Source changed';

        $this->reviews->refreshAroundPost($GLOBALS['wp_stub_posts'][1]);

        expect($GLOBALS['wp_stub_post_meta'][100][ContentMeta::REVIEW])->toBe('outdated');
    });

    it('does not read the translations again for another post', function () {
        reviewMachine();
        $GLOBALS['wp_stub_post_meta'][100][ContentMeta::REVIEW] = 'machine';
        $GLOBALS['wp_stub_posts'][1]->post_title = 'Source changed';

        // A post type that is not translated, a post of a person in another language, and a post with no language.
        $GLOBALS['pll_stub_untranslated_post_types'] = ['page'];
        $this->reviews->refreshAroundPost($GLOBALS['wp_stub_posts'][1]);
        $GLOBALS['pll_stub_untranslated_post_types'] = [];
        $GLOBALS['pll_stub_post_translations'][1] = ['fr' => 1, 'en' => 100];
        $this->reviews->refreshAroundPost($GLOBALS['wp_stub_posts'][1]);
        $GLOBALS['pll_stub_post_translations'][1] = [];
        $this->reviews->refreshAroundPost($GLOBALS['wp_stub_posts'][1]);

        expect($GLOBALS['wp_stub_post_meta'][100][ContentMeta::REVIEW])->toBe('machine');
    });

    it('skips the translations of a person when the source is saved', function () {
        reviewMachine();
        reviewPost(101, 'Handmade');
        $GLOBALS['pll_stub_post_translations'][1] = ['en' => 1, 'fr' => 100, 'de' => 101];

        $this->reviews->refreshAroundPost($GLOBALS['wp_stub_posts'][1]);

        expect($GLOBALS['wp_stub_post_meta'][100][ContentMeta::REVIEW])->toBe('machine');
        expect($GLOBALS['wp_stub_post_meta'][101] ?? [])->toBe([]);
    });

    it('tells a theme whether a post is a machine translation', function () {
        reviewMachine();
        $this->reviews->refreshPost(100);

        expect($this->reviews->isMachineTranslation(100))->toBeTrue();
        expect($this->reviews->isMachineTranslation($GLOBALS['wp_stub_posts'][100]))->toBeTrue();
        expect($this->reviews->isMachineTranslation((object) ['ID' => 100]))->toBeTrue();
        expect($this->reviews->isMachineTranslation(1))->toBeFalse();
        expect($this->reviews->isMachineTranslation(null))->toBeFalse();
        expect($this->reviews->isMachineTranslation((object) []))->toBeFalse();

        $GLOBALS['wp_stub_post'] = $GLOBALS['wp_stub_posts'][100];

        expect($this->reviews->isMachineTranslation())->toBeTrue();

        $this->reviews->approvePost(100);

        expect($this->reviews->isMachineTranslation(100))->toBeFalse();

        $GLOBALS['wp_stub_posts'][100]->post_title = 'Mine';
        $this->reviews->refreshPost(100);

        expect($this->reviews->isMachineTranslation(100))->toBeFalse();

        $GLOBALS['wp_stub_post_meta'][100][ContentMeta::REVIEW] = 'outdated';

        expect($this->reviews->isMachineTranslation(100))->toBeTrue();
    });
});

describe('Reviews of terms', function () {
    it('reads, stores and approves the state of a term translation', function () {
        reviewMachineTerm();
        reviewTerm(9, 'Handmade');

        expect($this->reviews->term(200))->toBe(Review::Machine);
        expect($GLOBALS['wp_stub_term_meta'][200][ContentMeta::REVIEW])->toBe('machine');
        expect($this->reviews->term(200))->toBe(Review::Machine);
        expect($this->reviews->term(9))->toBeNull();
        expect($this->reviews->approveTerm(200))->toBeTrue();
        expect($this->reviews->term(200))->toBe(Review::Reviewed);
        expect($this->reviews->approveTerm(200))->toBeFalse();
        expect($this->reviews->approveTerm(9))->toBeFalse();
        expect($this->reviews->approveTerm(999))->toBeFalse();
        expect($this->reviews->refreshTerm(999))->toBeNull();
    });

    it('reads the state of an edited and outdated term, and checks it', function () {
        reviewMachineTerm(true, true);

        expect($this->reviews->refreshTerm(200))->toBe(Review::EditedOutdated);
        expect($this->reviews->approveTerm(200))->toBeTrue();
        expect($this->reviews->term(200))->toBe(Review::Edited);
    });

    it('has no state for a term without a source', function () {
        reviewMachineTerm();
        $GLOBALS['pll_stub_term_translations'][200] = ['fr' => 200];

        expect($this->reviews->refreshTerm(200))->toBeNull();
        expect($this->reviews->approveTerm(200))->toBeFalse();
    });

    it('reads the translations of a term again when it is saved', function () {
        $french = reviewMachineTerm();
        $GLOBALS['wp_stub_term_meta'][200][ContentMeta::REVIEW] = 'machine';
        $french->name = 'Mine';

        $this->reviews->refreshAroundTerm(200, 'genre');

        expect($GLOBALS['wp_stub_term_meta'][200][ContentMeta::REVIEW])->toBe('edited');

        $GLOBALS['wp_stub_term_objects'][5]->name = 'Gardens changed';
        $french->name = '[fr] Gardens';
        $this->reviews->refreshAroundTerm(5, 'genre');

        expect($GLOBALS['wp_stub_term_meta'][200][ContentMeta::REVIEW])->toBe('outdated');
    });

    it('does not read the translations of a term again for another term', function () {
        reviewMachineTerm();
        reviewTerm(201, 'Handmade');
        $GLOBALS['pll_stub_term_translations'][5] = ['en' => 5, 'fr' => 200, 'de' => 201];
        $GLOBALS['wp_stub_term_meta'][200][ContentMeta::REVIEW] = 'machine';
        $GLOBALS['wp_stub_term_objects'][5]->name = 'Gardens changed';

        $this->reviews->refreshAroundTerm(5, 'genre');

        expect($GLOBALS['wp_stub_term_meta'][200][ContentMeta::REVIEW])->toBe('outdated');
        expect($GLOBALS['wp_stub_term_meta'][201] ?? [])->toBe([]);

        $GLOBALS['wp_stub_term_meta'][200][ContentMeta::REVIEW] = 'machine';
        $GLOBALS['pll_stub_untranslated_taxonomies'] = ['genre'];
        $this->reviews->refreshAroundTerm(5, 'genre');
        $GLOBALS['pll_stub_untranslated_taxonomies'] = [];
        $this->reviews->refreshAroundTerm(999, 'genre');
        $GLOBALS['pll_stub_term_translations'][5] = ['fr' => 5];
        $this->reviews->refreshAroundTerm(5, 'genre');

        expect($GLOBALS['wp_stub_term_meta'][200][ContentMeta::REVIEW])->toBe('machine');
    });
});

describe('ReviewAdmin columns and actions', function () {
    it('registers the hooks of the translated post types and taxonomies', function () {
        $GLOBALS['pll_stub_untranslated_post_types'] = ['post'];
        $GLOBALS['pll_stub_untranslated_taxonomies'] = ['category'];
        $GLOBALS['wp_stub_public_taxonomies'] = ['genre', 'category'];

        $this->admin->register();

        $hooks = array_column(wp_stub_get_calls('add_filter'), 'args');
        $hooks = [...$hooks, ...array_column(wp_stub_get_calls('add_action'), 'args')];
        $names = array_column($hooks, 'hook');

        expect($names)->toContain(
            'manage_page_posts_columns',
            'manage_page_posts_custom_column',
            'bulk_actions-edit-page',
            'handle_bulk_actions-edit-page',
            'manage_edit-genre_columns',
            'manage_genre_custom_column',
            'genre_row_actions',
        );
        expect($names)->not->toContain(
            'manage_post_posts_columns',
            'manage_attachment_posts_columns',
            'manage_edit-category_columns',
            'category_row_actions',
        );

        $GLOBALS['wp_stub_calls'] = [];
        $GLOBALS['pll_stub_languages'] = [];
        $this->admin->register();

        expect(wp_stub_get_calls('add_filter'))->toBe([]);
    });

    it('registers the row action of a custom translated taxonomy, with the term', function () {
        $GLOBALS['wp_stub_public_taxonomies'] = ['genre'];
        $this->admin->register();

        $call = array_values(array_filter(
            wp_stub_get_calls('add_filter'),
            static fn(array $call): bool => $call['args']['hook'] === 'genre_row_actions',
        ));

        expect($call)->toHaveCount(1);
        expect($call[0]['args']['priority'] ?? 10)->toBe(10);
    });

    it('adds the column and shows the state in it', function () {
        reviewMachine();
        reviewMachineTerm();
        $GLOBALS['wp_stub_post_meta'][100][ContentMeta::REVIEW] = 'reviewed';

        expect($this->admin->columns(['title' => 'Title']))->toBe([
            'title' => 'Title',
            'foehn_translate_review' => 'Translation',
        ]);
        expect(reviewOutput(fn() => $this->admin->postCell('foehn_translate_review', 100)))->toBe('Reviewed');
        expect(reviewOutput(fn() => $this->admin->postCell('foehn_translate_review', 1)))->toBe('');
        expect(reviewOutput(fn() => $this->admin->postCell('title', 100)))->toBe('');
        expect($this->admin->termCell('x', 'foehn_translate_review', 200))->toBe('xMachine');
        expect($this->admin->termCell('x', 'foehn_translate_review', 5))->toBe('x');
        expect($this->admin->termCell('x', 'name', 200))->toBe('x');
    });

    it('adds the bulk action, and marks the translations that the user can edit', function () {
        reviewMachine();
        reviewPost(101, 'Other');

        expect($this->admin->bulkActions(['trash' => 'Trash']))->toBe([
            'trash' => 'Trash',
            'foehn_translate_review' => 'Mark as reviewed',
        ]);
        expect($this->admin->bulk('/list', 'trash', [100]))->toBe('/list');
        expect($this->admin->bulk('/list', 'foehn_translate_review', [100]))->toBe('/list?foehn_reviewed=0');

        $GLOBALS['wp_stub_user_can']['edit_post'] = true;

        expect($this->admin->bulk('/list', 'foehn_translate_review', ['100', 101, 1]))->toBe('/list?foehn_reviewed=1');
        expect($this->reviews->post(100))->toBe(Review::Reviewed);
    });

    it('shows the filter and filters the main query on the stored state', function () {
        $_GET['foehn_review'] = 'edited';
        $html = reviewOutput(fn() => $this->admin->dropdown('page'));

        expect($html)->toContain('<select name="foehn_review">', '<option value="">All translation states</option>');
        expect($html)->toContain(
            '<option value="edited" selected="selected">Edited</option>',
            '<option value="machine">Machine</option>',
        );
        expect(reviewOutput(fn() => $this->admin->dropdown('page', 'bottom')))->toBe('');

        $GLOBALS['pll_stub_untranslated_post_types'] = ['page'];

        expect(reviewOutput(fn() => $this->admin->dropdown('page')))->toBe('');

        $GLOBALS['wp_stub_is_admin'] = true;
        $query = new WP_Query();
        $query->set('meta_query', [['key' => 'x', 'value' => '1']]);
        $this->admin->filter($query);

        expect($query->get('meta_query'))->toBe([
            ['key' => 'x', 'value' => '1'],
            ['key' => ContentMeta::REVIEW, 'value' => ['edited', 'edited_outdated'], 'compare' => 'IN'],
        ]);

        $query = new WP_Query();
        $this->admin->filter($query);

        expect($query->get('meta_query')[0]['value'])->toBe(['edited', 'edited_outdated']);
    });

    it('lists a machine translation that has no stored state yet as to review', function () {
        $GLOBALS['wp_stub_is_admin'] = true;
        $_GET['foehn_review'] = 'machine';
        $query = new WP_Query();

        $this->admin->filter($query);

        expect($query->get('meta_query'))->toBe([
            [
                'relation' => 'OR',
                ['key' => ContentMeta::REVIEW, 'value' => ['machine'], 'compare' => 'IN'],
                [
                    'relation' => 'AND',
                    ['key' => ContentMeta::REVIEW, 'compare' => 'NOT EXISTS'],
                    ['key' => ContentMeta::AI_TRANSLATED, 'compare' => 'EXISTS'],
                ],
            ],
        ]);
    });

    it('does not filter another query, another request or a value that is unknown', function () {
        $GLOBALS['wp_stub_is_admin'] = true;
        $secondary = new WP_Query(['post_type' => 'page']);
        $_GET['foehn_review'] = 'machine';
        $this->admin->filter($secondary);

        expect($secondary->get('meta_query'))->toBeFalsy();

        $GLOBALS['wp_stub_is_admin'] = false;
        $query = new WP_Query();
        $this->admin->filter($query);

        expect($query->get('meta_query'))->toBeFalsy();

        $GLOBALS['wp_stub_is_admin'] = true;
        $_GET['foehn_review'] = 'unknown';
        $this->admin->filter($query);
        $_GET['foehn_review'] = ['machine'];
        $this->admin->filter($query);

        expect($query->get('meta_query'))->toBeFalsy();
    });

    it('adds the row action to a translation that needs a person, for a user who can edit it', function () {
        $french = reviewMachine();
        reviewMachineTerm();
        $GLOBALS['wp_stub_user_can'] = ['edit_post' => true, 'edit_term' => true];

        $actions = $this->admin->postRowActions(['edit' => 'Edit'], $french);

        expect(array_keys($actions))->toBe(['edit', 'foehn_translate_review']);
        expect($actions['foehn_translate_review'])
            ->toContain(
                '<a href="',
                'action=foehn_translate_review',
                'kind=post',
                'id=100',
                '_wpnonce=' . wp_create_nonce('foehn_translate_review_post_100'),
                'Mark as reviewed</a>',
            );

        $term = $this->admin->termRowActions([], $GLOBALS['wp_stub_term_objects'][200]);

        expect($term['foehn_translate_review'])->toContain('kind=term', 'id=200');

        $this->reviews->approvePost(100);
        $this->reviews->approveTerm(200);

        expect($this->admin->postRowActions([], $french))->toBe([]);
        expect($this->admin->termRowActions([], $GLOBALS['wp_stub_term_objects'][200]))->toBe([]);
    });

    it('adds no row action without the capability, or for a post of a person', function () {
        $french = reviewMachine();
        reviewMachineTerm();

        expect($this->admin->postRowActions([], $french))->toBe([]);
        expect($this->admin->termRowActions([], $GLOBALS['wp_stub_term_objects'][200]))->toBe([]);

        $GLOBALS['wp_stub_user_can'] = ['edit_post' => true, 'edit_term' => true];

        expect($this->admin->postRowActions([], $GLOBALS['wp_stub_posts'][1]))->toBe([]);
    });
});

describe('ReviewAdmin handler', function () {
    $request = function (array $query = [], bool $capable = true, ?string $nonce = null) {
        $query += ['kind' => 'post', 'id' => '100'];
        $_GET = $query
        + [
            '_wpnonce' => $nonce ?? wp_create_nonce(ReviewAdmin::nonceAction(
                is_string($query['kind']) ? $query['kind'] : 'post',
                (int) $query['id'],
            )),
        ];
        $GLOBALS['wp_stub_user_can'] = ['edit_post' => $capable, 'edit_term' => $capable];
        $GLOBALS['wp_stub_referer'] = 'http://example.com/wp/wp-admin/edit.php?post_type=page';
    };

    it('marks a post as reviewed and goes back to the list', function () use ($request) {
        reviewMachine();
        $request();

        $this->admin->handle();

        expect($this->reviews->post(100))->toBe(Review::Reviewed);
        expect(wp_stub_get_calls('wp_die'))->toBe([]);
        expect(wp_stub_get_calls('wp_safe_redirect')[0]['args']['location'])
            ->toBe('http://example.com/wp/wp-admin/edit.php?post_type=page&foehn_reviewed=1');
    });

    it('marks a term as reviewed, and goes to the admin when there is no referrer', function () use ($request) {
        reviewMachineTerm();
        $request(['kind' => 'term', 'id' => '200']);
        unset($GLOBALS['wp_stub_referer']);

        $this->admin->handle();

        expect($this->reviews->term(200))->toBe(Review::Reviewed);
        expect(wp_stub_get_calls('wp_safe_redirect')[0]['args']['location'])->toContain('foehn_reviewed=1');
    });

    it('says when there was nothing to mark', function () use ($request) {
        reviewMachine(true);
        $request();

        $this->admin->handle();

        expect((string) wp_stub_get_calls('wp_safe_redirect')[0]['args']['location'])->toEndWith('foehn_reviewed=0');
    });

    it('refuses a request without the nonce, the capability, a good kind or an id', function (
        array $query,
        bool $capable,
        ?string $nonce,
    ) use ($request) {
        reviewMachine();
        $request($query, $capable, $nonce);

        $this->admin->handle();

        expect(wp_stub_get_calls('wp_die')[0]['args']['args'])->toBe(['response' => 403]);
        expect(wp_stub_get_calls('wp_safe_redirect'))->toBe([]);
        expect($this->reviews->post(100))->toBe(Review::Machine);
    })->with([
        'no capability' => [[], false, null],
        'a wrong nonce' => [[], true, 'wrong'],
        'the nonce of another post' => [[], true, 'nonce-of-1'],
        'an unknown kind' => [['kind' => 'user'], true, null],
        'no id' => [['id' => '0'], true, null],
        'a kind that is not a text' => [['kind' => ['post']], true, null],
    ]);

    it('refuses a request with no argument', function () {
        $this->admin->handle();

        expect(wp_stub_get_calls('wp_die'))->toHaveCount(1);
    });

    it('tells how many translations were marked', function () {
        expect(reviewOutput(fn() => $this->admin->notice()))->toBe('');

        $_GET['foehn_reviewed'] = '1';

        expect(reviewOutput(fn() => $this->admin->notice()))
            ->toBe('<div class="notice notice-success is-dismissible"><p>1 translation marked as reviewed.</p></div>');

        $_GET['foehn_reviewed'] = '3';

        expect(reviewOutput(fn() => $this->admin->notice()))->toContain('3 translations marked as reviewed.');

        $_GET['foehn_reviewed'] = '0';

        expect(reviewOutput(fn() => $this->admin->notice()))
            ->toContain('notice-warning', 'There was no translation to mark as reviewed.');
    });
});

describe('ReviewAdmin box and hooks', function () {
    it('adds a box to the editor of a translation of Føhn', function () {
        $french = reviewMachine();

        $this->admin->metaBox('page', $GLOBALS['wp_stub_posts'][1]);
        $this->admin->metaBox('page', null);

        expect(wp_stub_get_calls('add_meta_box'))->toBe([]);

        $this->admin->metaBox('page', $french);

        $call = wp_stub_get_calls('add_meta_box')[0]['args'];

        expect($call['id'])->toBe('foehn-translate-review');
        expect($call['screen'])->toBe('page');

        $GLOBALS['wp_stub_user_can']['edit_post'] = true;

        expect(reviewOutput(fn() => $this->admin->renderMetaBox($french)))
            ->toContain('<p>State: Machine</p>', 'class="button"', 'Mark as reviewed');

        $GLOBALS['wp_stub_user_can']['edit_post'] = false;

        expect(reviewOutput(fn() => $this->admin->renderMetaBox($french)))->not->toContain('Mark as reviewed');
        expect(reviewOutput(fn() => $this->admin->renderMetaBox($GLOBALS['wp_stub_posts'][1])))->toBe('');
    });

    it('keeps the state up to date when a post or a term is saved', function () {
        $french = reviewMachine();
        reviewMachineTerm(true);
        $french->post_title = 'Mine';

        $this->admin->postSaved(100, $french);

        expect($GLOBALS['wp_stub_post_meta'][100][ContentMeta::REVIEW])->toBe('edited');

        $GLOBALS['wp_stub_post_meta'][100][ContentMeta::REVIEW] = 'machine';
        $french->post_type = 'revision';
        $this->admin->postSaved(100, $french);

        expect($GLOBALS['wp_stub_post_meta'][100][ContentMeta::REVIEW])->toBe('machine');

        $this->admin->termSaved(200, 200, 'genre');

        expect($GLOBALS['wp_stub_term_meta'][200][ContentMeta::REVIEW])->toBe('edited');
    });
});

describe('ReviewExtension', function () {
    it('gives the functions and the test to Twig', function () {
        reviewMachine();
        $this->reviews->refreshPost(100);
        $extension = new ReviewExtension($this->reviews);
        $functions = [];

        foreach ($extension->getFunctions() as $function) {
            $functions[$function->getName()] = $function->getCallable();
        }

        expect(array_keys($functions))->toBe(['is_machine_translation', 'translation_review']);
        expect($functions['is_machine_translation'](100))->toBeTrue();
        expect($functions['translation_review'](100))->toBe('machine');
        expect($functions['translation_review'](1))->toBeNull();
        expect($extension->getTests()[0]->getName())->toBe('machine_translation');
        expect($extension->getTests()[0]->getCallable()($GLOBALS['wp_stub_posts'][100]))->toBeTrue();
    });
});

describe('ReviewItems', function () {
    beforeEach(function () {
        $this->items = new ReviewItems($this->config, $this->reviews);
        $this->targets = ['fr' => new TargetLanguage('fr', 'fr_FR', 'en-fr', 'fake')];
    });

    it('lists the posts that need a person', function () {
        reviewMachine();
        $source = $GLOBALS['wp_stub_posts'][1];
        $GLOBALS['wp_stub_posts'][100]->post_title = 'L&#8217;image';
        $GLOBALS['wp_stub_post_meta'][100][ContentMeta::DIGEST] = ContentMeta::digest(
            'L&#8217;image',
            'Body 100',
            $GLOBALS['wp_stub_posts'][100]->post_excerpt,
        );

        $rows = $this->items->posts($this->targets, [$source]);

        expect($rows)->toBe([
            [
                'type' => 'post',
                'language' => 'fr',
                'id' => 100,
                'title' => 'L’image',
                'review' => 'machine',
                'edit' => 'http://example.com/wp/wp-admin/post.php?post=100&action=edit',
                'source' => 1,
                'command' => 'content',
            ],
        ]);

        $this->reviews->approvePost(100);

        expect($this->items->posts($this->targets, [$source]))->toBe([]);

        $GLOBALS['wp_stub_posts'][100]->post_title = 'Mine';
        $GLOBALS['wp_stub_posts'][1]->post_title = 'Changed';

        expect($this->items->posts($this->targets, [$source])[0]['review'])->toBe('edited_outdated');
        expect($this->items->posts(['de' => $this->targets['fr']], [$source]))->toBe([]);

        $GLOBALS['pll_stub_languages'] = [];

        expect($this->items->posts($this->targets, [$source]))->toBe([]);
        expect($this->items->terms($this->targets, [
            $GLOBALS['wp_stub_term_objects'][5] ?? reviewTerm(5, 'Gardens'),
        ]))->toBe([]);
        expect($this->items->menus($this->targets, ['header']))->toBe([]);
    });

    it('lists the terms that need a person', function () {
        reviewMachineTerm();
        $source = $GLOBALS['wp_stub_term_objects'][5];

        $rows = $this->items->terms($this->targets, [$source]);

        expect($rows)->toBe([
            [
                'type' => 'genre',
                'language' => 'fr',
                'id' => 200,
                'title' => '[fr] Gardens',
                'review' => 'machine',
                'edit' => 'http://example.com/wp/wp-admin/term.php?taxonomy=genre&tag_ID=200',
                'source' => 5,
                'command' => 'terms',
            ],
        ]);

        $this->reviews->approveTerm(200);

        expect($this->items->terms($this->targets, [$source]))->toBe([]);
        expect($this->items->terms(['de' => $this->targets['fr']], [$source]))->toBe([]);
    });

    it('lists the options that a person changed and whose source changed since', function () {
        \Studiometa\Foehn\Settings\Settings::clear();
        \Studiometa\Foehn\Settings\Settings::register(
            'texts',
            ['banner' => \Studiometa\Foehn\Settings\Setting::string(translatable: true)],
            stdClass::class,
        );
        $GLOBALS['wp_stub_options'] = ['banner' => 'Hello'];

        expect($this->items->options($this->targets, ['setting:banner']))->toBe([]);

        $GLOBALS['wp_stub_options']['banner_fr'] = 'Mine';
        $GLOBALS['wp_stub_options']['foehn_translate_settings'] = [
            'fr' => ['banner' => ['source' => sha1('Old'), 'value' => sha1('[fr] Old')]],
        ];

        expect($this->items->options($this->targets, ['setting:banner']))->toBe([
            [
                'type' => 'setting',
                'language' => 'fr',
                'id' => 'setting:banner',
                'title' => 'setting:banner',
                'review' => 'edited_outdated',
                'edit' => '',
                'source' => 0,
                'command' => '',
            ],
        ]);

        \Studiometa\Foehn\Settings\Settings::clear();
    });
});

describe('Reviews learning', function () {
    beforeEach(function () {
        $this->directory = translateTempDirectory();
        $this->config = new TranslationConfig(languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'fake']], directory: $this->directory);
        $this->reviews = new Reviews($this->config);
        $this->memory = fn(): array => is_file($this->directory . '/foehn-translate/memory-en-fr.php') ? include $this->directory . '/foehn-translate/memory-en-fr.php' : [];
        $this->human = fn(string $source, string $format = 'text'): ?string => ($this->memory)()[sha1($format . "\0" . $source)][0] ?? null;
    });

    afterEach(function () {
        translateRemoveDirectory($this->directory);
    });

    it('learns the text that a person approves', function () {
        reviewMachine();

        expect($this->reviews->approvePost(100))->toBeTrue();
        expect(($this->human)('Source'))->toBe('[fr] Source');
        expect(array_column(($this->memory)(), 1))->toBe(['human', 'human']);
    });

    it('reads the translatable attributes of the blocks, when it has them', function () {
        $this->reviews = new Reviews($this->config, new Studiometa\Foehn\Translate\Content\FoehnBlocks(translateDiscoveryRunner()));
        $french = reviewMachine();

        expect($this->reviews->approvePost(100))->toBeTrue();
        expect(($this->human)('Source'))->toBe('[fr] Source');

        $french->post_title = 'Mine';
        $this->reviews->refreshAroundPost($french);

        expect(($this->human)('Source'))->toBe('Mine');
    });

    it('learns the text of a term that a person approves', function () {
        reviewMachineTerm();

        expect($this->reviews->approveTerm(200))->toBeTrue();
        expect(($this->human)('Gardens'))->toBe('[fr] Gardens');
    });

    it('learns what a person wrote when a translation is saved, and only then', function () {
        $french = reviewMachine();
        $this->reviews->refreshAroundPost($french);

        expect(($this->memory)())->toBe([]);

        $french->post_title = 'Mine';
        $this->reviews->refreshAroundPost($french);

        expect(($this->human)('Source'))->toBe('Mine');
    });

    it('learns what a person wrote when a term is saved, and only then', function () {
        $french = reviewMachineTerm();
        $this->reviews->refreshAroundTerm(200, 'genre');

        expect(($this->memory)())->toBe([]);

        $french->name = 'Mine';
        $this->reviews->refreshAroundTerm(200, 'genre');

        expect(($this->human)('Gardens'))->toBe('Mine');
    });

    it('learns nothing for a language that TranslationConfig does not have', function () {
        $this->reviews = new Reviews(new TranslationConfig(languages: ['de' => ['locale' => 'de_DE', 'driver' => 'fake']], directory: $this->directory));
        $french = reviewMachine(edited: true);
        reviewMachineTerm(edited: true);

        $this->reviews->refreshAroundPost($french);
        $this->reviews->refreshAroundTerm(200, 'genre');
        $this->reviews->approvePost(100);
        $this->reviews->approveTerm(200);

        expect(($this->memory)())->toBe([]);
    });

    it('learns nothing when the source is gone, or the translation has no language', function () {
        $french = reviewMachine(edited: true);
        $GLOBALS['pll_stub_post_translations'][100] = ['fr' => 100];

        $this->reviews->refreshAroundPost($french);

        expect(($this->memory)())->toBe([]);
    });
});
