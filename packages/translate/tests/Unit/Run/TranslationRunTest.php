<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Content\ContentMeta;
use Studiometa\Foehn\Translate\Content\ContentTranslator;
use Studiometa\Foehn\Translate\Content\Status;
use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Run\ContentReport;
use Studiometa\Foehn\Translate\Run\MemoryOutput;
use Studiometa\Foehn\Translate\Run\RunLock;

function runPost(int $id, string $title = 'Title', string $content = '<p>Body</p>', string $excerpt = ''): WP_Post
{
    $post = new WP_Post();
    $post->ID = $id;
    $post->post_title = $title;
    $post->post_content = $content;
    $post->post_excerpt = $excerpt;
    $post->post_type = 'page';
    $GLOBALS['wp_stub_posts'][$id] = $post;

    return $post;
}

/**
 * Post 100 as the French translation of post 1, with the digests of the plugin.
 */
function runFrenchTranslation(WP_Post $source, string $sourceDigest, bool $edited = false): WP_Post
{
    $french = runPost(100, '[fr] Title', '[fr] <p>Body</p>');
    $GLOBALS['pll_stub_post_translations'][$source->ID] = ['en' => $source->ID, 'fr' => 100];
    $GLOBALS['pll_stub_post_translations'][100] = ['en' => $source->ID, 'fr' => 100];
    $GLOBALS['wp_stub_post_meta'][100] = [
        ContentMeta::DIGEST => $edited
            ? 'other'
            : ContentMeta::digest($french->post_title, $french->post_content, $french->post_excerpt),
        ContentMeta::SOURCE_DIGEST => $sourceDigest,
    ];

    return $french;
}

beforeEach(function () {
    wp_stub_reset();
    $this->wpdb = $GLOBALS['wpdb'] ?? null;
    $GLOBALS['wpdb'] = migrationLockDatabase();
    $GLOBALS['wp_stub_posts'] = [];
    $GLOBALS['wp_stub_post_meta'] = [];
    menuStubsReset();
    $GLOBALS['pll_stub_languages'] = ['en' => 'English', 'fr' => 'Français'];

    $this->directory = translateTempDirectory();
    $this->config = new TranslationConfig(
        source: 'en',
        languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'fake']],
        directory: $this->directory . '/languages',
    );
    $this->run = translateRun($this->config);
    $this->output = new MemoryOutput();

    $this->source = runPost(1);
    $GLOBALS['pll_stub_post_translations'][1] = ['en' => 1];
    $GLOBALS['wp_stub_get_posts'] = [$this->source];
    $GLOBALS['wp_stub_stylesheet_directory'] = $this->directory . '/theme';
    mkdir($this->directory . '/theme', 0o777, true);
    file_put_contents($this->directory . '/theme/Hooks.php', "<?php __('Hello', 'test-theme');");
    // The translation that WordPress would create.
    runPost(100, '[fr] Title', '[fr] <p>Body</p>');
});

afterEach(function () {
    $GLOBALS['wpdb'] = $this->wpdb;
    unset($GLOBALS['wp_stub_stylesheet_directory'], $GLOBALS['wp_stub_get_posts'], $GLOBALS['wp_stub_insert_post']);
    translateRemoveDirectory($this->directory);
});

describe('TranslationRun content problem', function () {
    it('is none with Polylang', function () {
        expect($this->run->contentProblem())->toBeNull();
    });

    it('says that no multilingual plugin is active', function () {
        $GLOBALS['pll_stub_languages'] = [];

        expect($this->run->contentProblem())->toContain('No multilingual plugin is active');
    });

    it('says that WPML cannot write translations', function () {
        $GLOBALS['pll_stub_languages'] = [];
        wpml_stub_install();
        $GLOBALS['wpml_stub_languages'] = ['en' => 'English', 'fr' => 'Français'];

        expect($this->run->contentProblem())->toContain('cannot write translations yet');
    });
});

describe('TranslationRun sources', function () {
    it('gives the posts of the source language', function () {
        $french = runPost(2);
        $GLOBALS['pll_stub_post_translations'][2] = ['fr' => 2];
        $GLOBALS['wp_stub_get_posts'] = [$this->source, $french, 'not a post'];

        expect($this->run->sources())->toBe([$this->source]);

        $query = wp_stub_get_calls('get_posts')[0]['args']['args'];

        expect($query['post_type'])->toBe(['post', 'page']);
        expect($query['post_status'])->toBe('publish');
        expect($query)->not->toHaveKey('post__in');
    });

    it('gives the translated post types that are not public, and leaves out the media and the internal types', function () {
        $GLOBALS['wp_stub_private_post_types'] = ['testimonial'];

        $this->run->sources();

        $query = wp_stub_get_calls('get_posts')[0]['args']['args'];

        expect($query['post_type'])->toBe(['post', 'page', 'testimonial']);

        $GLOBALS['pll_stub_untranslated_post_types'] = ['testimonial'];
        $this->run->sources();

        expect(wp_stub_get_calls('get_posts')[1]['args']['args']['post_type'])->toBe(['post', 'page']);
        unset($GLOBALS['wp_stub_private_post_types']);
    });

    it('reads one post type and some ids', function () {
        $this->run->sources('page', [1, 3]);

        $query = wp_stub_get_calls('get_posts')[0]['args']['args'];

        expect($query['post_type'])->toBe(['page']);
        expect($query['post__in'])->toBe([1, 3]);
    });

    it('stops for a post type that is not translated', function () {
        $GLOBALS['pll_stub_untranslated_post_types'] = ['book'];

        $this->run->sources('book');
    })->throws(InvalidArgumentException::class, 'The post type "book" is not translated');

    it('stops for a post type that is not content, also when it is asked for', function (string $type) {
        $this->run->sources($type);
    })->with(['attachment', 'revision', 'nav_menu_item'])->throws(InvalidArgumentException::class, 'is not content');

    it('gives nothing when no post type is translated', function () {
        $GLOBALS['pll_stub_untranslated_post_types'] = ['post', 'page'];

        expect($this->run->sources())->toBe([]);
        expect(wp_stub_get_calls('get_posts'))->toBe([]);
    });

    it('stops without a multilingual plugin', function () {
        $GLOBALS['pll_stub_languages'] = [];

        $this->run->sources();
    })->throws(InvalidArgumentException::class, 'No multilingual plugin is active.');
});

describe('TranslationRun statuses', function () {
    it('counts the status of each post in each language', function () {
        $statuses = $this->run->statuses($this->config->targets(), [$this->source]);

        expect($statuses['fr']['untranslated'])->toBe([1]);
        expect($statuses['fr']['translated'])->toBe([]);

        runFrenchTranslation($this->source, ContentTranslator::sourceDigest($this->source));

        expect($this->run->statuses($this->config->targets(), [$this->source])['fr']['translated'])->toBe([1]);

        runFrenchTranslation($this->source, 'old');

        expect($this->run->statuses($this->config->targets(), [$this->source])['fr']['outdated'])->toBe([1]);

        runFrenchTranslation($this->source, 'old', edited: true);

        expect($this->run->statuses($this->config->targets(), [$this->source])['fr']['edited'])->toBe([1]);
    });

    it('stops without a multilingual plugin', function () {
        $GLOBALS['pll_stub_languages'] = [];

        $this->run->statuses($this->config->targets(), []);
    })->throws(InvalidArgumentException::class);
});

describe('TranslationRun content', function () {
    it('creates the translation of a post', function () {
        $report = $this->run->content($this->config->targets(), [$this->source], 0, Budget::unlimited(), $this->output);

        expect($report)->toBeInstanceOf(ContentReport::class);
        expect([$report->created, $report->updated, $report->failed, $report->stopped, $report->locked])->toBe([1, 0, 0, false, false]);
        expect($this->output->lines)->toBe(['fr: post 1 "Title" (page) created.']);
        expect(wp_stub_get_calls('wp_insert_post')[0]['args']['postarr']['post_title'])->toBe('[fr] Title');
        expect($GLOBALS['wp_stub_options'][RunLock::OPTION] ?? null)->toBeNull();
    });

    it('updates the translation of a post whose source changed', function () {
        runFrenchTranslation($this->source, 'old');

        $report = $this->run->content($this->config->targets(), [$this->source], 0, Budget::unlimited(), $this->output);

        expect([$report->created, $report->updated])->toBe([0, 1]);
        expect($this->output->lines)->toBe(['fr: post 1 "Title" (page) updated in post 100.']);
    });

    it('counts the posts that are up to date and the posts that a person edited', function () {
        runFrenchTranslation($this->source, ContentTranslator::sourceDigest($this->source));
        $report = $this->run->content($this->config->targets(), [$this->source], 0, Budget::unlimited(), $this->output);

        expect($report->upToDate)->toBe(1);

        runFrenchTranslation($this->source, 'old', edited: true);
        $report = $this->run->content($this->config->targets(), [$this->source], 0, Budget::unlimited(), $this->output);

        expect($report->edited)->toBe(1);
        expect($this->output->lines)->toBe([]);
    });

    it('counts a translation that Føhn never wrote apart from one that a person edited', function () {
        runFrenchTranslation($this->source, 'old');
        $GLOBALS['wp_stub_post_meta'][100] = [];

        $report = $this->run->content($this->config->targets(), [$this->source], 0, Budget::unlimited(), $this->output);

        expect([$report->edited, $report->unmanaged, $report->written()])->toBe([0, 1, 0]);
        expect($report->summary())->toBe('0 created, 0 updated, 0 up to date, 0 edited by a person, 1 not managed by Føhn, 0 failed.');
        expect($this->output->lines)->toBe([]);
    });

    it('says what the memory learned from a translation that a person edited', function () {
        $french = runFrenchTranslation($this->source, ContentTranslator::sourceDigest($this->source), edited: true);
        $french->post_title = 'Titel';
        $GLOBALS['wp_stub_post_meta'][100][ContentMeta::AI_TRANSLATED] = '1';

        $report = $this->run->content($this->config->targets(), [$this->source], 0, Budget::unlimited(), $this->output);

        expect($report->edited)->toBe(1);
        expect($this->output->lines)->toBe(['fr: post 1: learned 2 human segments from the edit of a person.']);

        // Nothing is new the second time.
        $this->output->lines = [];
        $this->run->content($this->config->targets(), [$this->source], 0, Budget::unlimited(), $this->output);

        expect($this->output->lines)->toBe([]);
    });

    it('says what the memory could not learn', function () {
        runFrenchTranslation($this->source, 'old', edited: true);
        $GLOBALS['wp_stub_post_meta'][100][ContentMeta::AI_TRANSLATED] = '1';

        $this->run->content($this->config->targets(), [$this->source], 0, Budget::unlimited(), $this->output);

        expect($this->output->lines)->toBe([
            'fr: post 1: nothing learned from post 100, because its structure is not the one of the source.',
        ]);
    });

    it('translates an edited post again when it is asked', function () {
        runFrenchTranslation($this->source, 'old', edited: true);

        $report = $this->run->content(
            $this->config->targets(),
            [$this->source],
            0,
            Budget::unlimited(),
            $this->output,
            true,
        );

        expect([$report->updated, $report->edited])->toBe([1, 0]);
        expect($this->output->lines)->toContain('fr: post 1 "Title" (page) updated in post 100.');
    });

    it('stops at the limit of translations', function () {
        $other = runPost(3);
        $GLOBALS['pll_stub_post_translations'][3] = ['en' => 3];

        $report = $this->run->content(
            $this->config->targets(),
            [$this->source, $other],
            1,
            Budget::unlimited(),
            $this->output,
        );

        expect([$report->created, $report->stopped])->toBe([1, true]);
        expect($this->output->lines[1])
            ->toBe('Warning: The limit of 1 translations is reached. Run the command again for the rest.');
    });

    it('stops when the time budget is spent', function () {
        $report = $this->run->content($this->config->targets(), [$this->source], 0, Budget::spent(), $this->output);

        expect([$report->created, $report->stopped])->toBe([0, true]);
        expect($this->output->lines)->toBe([
            'Warning: The time budget ended the run. Run the command again for the rest.',
        ]);
    });

    it('counts a post that WordPress did not save and goes on', function () {
        $GLOBALS['wp_stub_insert_post'] = new WP_Error('db', 'No database.');

        $report = $this->run->content($this->config->targets(), [$this->source], 0, Budget::unlimited(), $this->output);

        expect($report->failed)->toBe(1);
        expect($this->output->lines[0])->toStartWith('Warning: fr: post 1 "Title" (page) failed: WordPress did not save the translation of post 1 into "fr"');
    });

    it('skips a language whose driver is unknown', function () {
        $config = new TranslationConfig(languages: ['fr' => [
            'locale' => 'fr_FR',
            'driver' => 'nope',
        ]], directory: $this->directory);

        $report = translateRun($config)->content(
            $config->targets(),
            [$this->source],
            0,
            Budget::unlimited(),
            $this->output,
        );

        expect($report->created)->toBe(0);
        expect($this->output->lines[0])->toStartWith('Warning: fr: failed: Unknown driver "nope"');
    });

    it('skips a language whose engine is not available', function () {
        $config = new TranslationConfig(languages: ['fr' => [
            'locale' => 'fr_FR',
            'driver' => 'bergamot',
        ]], directory: $this->directory);

        $report = translateRun($config)->content(
            $config->targets(),
            [$this->source],
            0,
            Budget::unlimited(),
            $this->output,
        );

        expect($report->created)->toBe(0);
        expect($this->output->lines[0])->toStartWith('Warning: fr: ');
    });

    it('skips the content when the plugin cannot write translations', function () {
        $GLOBALS['pll_stub_languages'] = [];
        wpml_stub_install();
        $GLOBALS['wpml_stub_languages'] = ['en' => 'English', 'fr' => 'Français'];

        $report = $this->run->content($this->config->targets(), [$this->source], 0, Budget::unlimited(), $this->output);

        expect($report->created)->toBe(0);
        expect($this->output->lines[0])->toStartWith('Warning: fr: skipped: Translating content needs Polylang');
    });

    it('does nothing while another run holds the lock', function () {
        new RunLock()->acquire(time());

        $report = $this->run->content($this->config->targets(), [$this->source], 0, Budget::unlimited(), $this->output);

        expect($report->locked)->toBeTrue();
        expect($report->written())->toBe(0);
        expect($this->output->lines)->toBe(['Warning: Another translation run is in progress. Nothing was done.']);
    });
});

describe('TranslationRun terms', function () {
    beforeEach(function () {
        $GLOBALS['wp_stub_term_objects'] = [];
        $GLOBALS['wp_stub_term_meta'] = [];
        unset($GLOBALS['wp_stub_update_term'], $GLOBALS['pll_stub_insert_term']);
        $GLOBALS['wp_stub_public_taxonomies'] = ['genre', 'nav_menu', 'post_format'];
        $this->term = termFixture(5, 'Gardens', '', 0, 'genre');
        $GLOBALS['pll_stub_term_translations'][5] = ['en' => 5];
        $GLOBALS['wp_stub_terms'] = [
            'genre' => [$this->term],
            'category' => [],
            'post_tag' => [],
            'nav_menu' => [termFixture(7, 'Menu', '', 0, 'nav_menu')],
        ];
    });

    it('gives the terms of the source language of the translated taxonomies, without the menus', function () {
        $GLOBALS['pll_stub_term_translations'][6] = ['fr' => 6];
        $GLOBALS['wp_stub_terms']['post_tag'] = [termFixture(6, 'Jardins', '', 0, 'post_tag'), 'not a term'];

        expect($this->run->termSources())->toBe([$this->term]);
        expect($this->run->termSources('genre'))->toBe([$this->term]);
        expect($GLOBALS['wp_stub_terms_args'])->toMatchArray([
            'taxonomy' => 'genre',
            'hide_empty' => false,
            'lang' => '',
        ]);
    });

    it('reads some ids only', function () {
        expect($this->run->termSources(null, [5]))->toBe([$this->term]);
        expect($this->run->termSources(null, [9]))->toBe([]);
    });

    it('leaves out the default category and its translations', function () {
        $default = termFixture(1, 'Uncategorized', '', 0, 'category');
        $other = termFixture(2, 'News', '', 0, 'category');
        $GLOBALS['pll_stub_term_translations'][1] = ['en' => 1, 'fr' => 11];
        $GLOBALS['pll_stub_term_translations'][2] = ['en' => 2];
        $GLOBALS['wp_stub_terms']['category'] = [$default, $other];
        $GLOBALS['wp_stub_options']['default_category'] = '1';

        expect($this->run->termSources('category'))->toBe([$other]);
    });

    it('puts the parents before their children', function () {
        $parent = termFixture(8, 'Parks', '', 0, 'genre');
        $child = termFixture(3, 'Small parks', '', 8, 'genre');
        $loop = termFixture(9, 'Loop', '', 9, 'genre');
        $GLOBALS['pll_stub_term_translations'][8] = ['en' => 8];
        $GLOBALS['pll_stub_term_translations'][3] = ['en' => 3];
        $GLOBALS['pll_stub_term_translations'][9] = ['en' => 9];
        $GLOBALS['wp_stub_terms']['genre'] = [$child, $this->term, $parent, $loop];

        expect(array_map(static fn(WP_Term $term): int => $term->term_id, $this->run->termSources('genre')))->toBe([
            5,
            8,
            3,
            9,
        ]);
    });

    it('stops for a taxonomy that is not translated', function () {
        $GLOBALS['pll_stub_untranslated_taxonomies'] = ['genre'];

        $this->run->termSources('genre');
    })->throws(InvalidArgumentException::class, 'The taxonomy "genre" is not translated');

    it('stops without a multilingual plugin', function () {
        $GLOBALS['pll_stub_languages'] = [];

        $this->run->termSources();
    })->throws(InvalidArgumentException::class);

    it('creates the translation of a term', function () {
        $GLOBALS['pll_stub_insert_term'] = 50;
        termFixture(50, '[fr] Gardens', '', 0, 'genre');

        $report = $this->run->terms($this->config->targets(), [$this->term], 0, Budget::unlimited(), $this->output);

        expect([$report->created, $report->updated, $report->failed, $report->stopped, $report->locked])->toBe([1, 0, 0, false, false]);
        expect($this->output->lines)->toBe(['fr: term 5 "Gardens" (genre) created.']);
        expect(wp_stub_get_calls('pll_insert_term')[0]['args'])->toMatchArray(['term' => '[fr] Gardens', 'taxonomy' => 'genre', 'language' => 'fr']);
        expect($GLOBALS['wp_stub_options'][RunLock::OPTION] ?? null)->toBeNull();
    });

    it('counts a term that WordPress did not save and goes on', function () {
        $GLOBALS['pll_stub_insert_term'] = new WP_Error('bad', 'No.');

        $report = $this->run->terms($this->config->targets(), [$this->term], 0, Budget::unlimited(), $this->output);

        expect($report->failed)->toBe(1);
        expect($this->output->lines[0])->toBe('Warning: fr: term 5 "Gardens" (genre) failed: WordPress did not save the translation of term 5 into "fr": No.');
    });

    it('stops at the limit and when the time budget is spent', function () {
        $GLOBALS['pll_stub_insert_term'] = 50;
        termFixture(50, '[fr] Gardens', '', 0, 'genre');
        $other = termFixture(6, 'Parks', '', 0, 'genre');
        $GLOBALS['pll_stub_term_translations'][6] = ['en' => 6];

        $report = $this->run->terms(
            $this->config->targets(),
            [$this->term, $other],
            1,
            Budget::unlimited(),
            $this->output,
        );

        expect([$report->created, $report->stopped])->toBe([1, true]);
        expect($this->output->lines)
            ->toContain('Warning: The limit of 1 translations is reached. Run the command again for the rest.');
    });

    it('does nothing while another run holds the lock', function () {
        new RunLock()->acquire(time());

        $report = $this->run->terms($this->config->targets(), [$this->term], 0, Budget::unlimited(), $this->output);

        expect($report->locked)->toBeTrue();
        expect(wp_stub_get_calls('pll_insert_term'))->toBe([]);
    });

    it('counts the status of each term by taxonomy and language', function () {
        $statuses = $this->run->termStatuses($this->config->targets(), [$this->term]);

        expect($statuses['genre']['fr']['untranslated'])->toBe([5]);
        expect($statuses['genre']['fr']['translated'])->toBe([]);
        expect($this->run->termStatuses($this->config->targets(), []))->toBe([]);
    });

    it('stops without a multilingual plugin to count', function () {
        $GLOBALS['pll_stub_languages'] = [];

        $this->run->termStatuses($this->config->targets(), []);
    })->throws(InvalidArgumentException::class);
});

describe('TranslationRun run', function () {
    it('has nothing to do without a language', function () {
        $run = translateRun(new TranslationConfig(directory: $this->directory));

        expect($run->run(Budget::unlimited(), $this->output))->toBeNull();
        expect($this->output->lines)->toBe([
            'Warning: TranslationConfig has no language: there is nothing to translate.',
        ]);
    });

    it('translates the strings, then the content', function () {
        $report = $this->run->run(Budget::unlimited(), $this->output);

        expect($report?->created)->toBe(1);
        expect(is_file($this->directory . '/languages/themes/test-theme-fr_FR.l10n.php'))->toBeTrue();
        expect($this->output->lines)->toContain('fr: post 1 "Title" (page) created.');
        expect($GLOBALS['wp_stub_options'][RunLock::OPTION] ?? null)->toBeNull();
    });

    it('translates only the languages that it is given', function () {
        $GLOBALS['pll_stub_languages']['de'] = 'Deutsch';
        $config = new TranslationConfig(
            source: 'en',
            languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'fake'], 'de' => ['locale' => 'de_DE', 'driver' => 'fake']],
            directory: $this->directory . '/languages',
        );

        $report = translateRun($config)->run(Budget::unlimited(), $this->output, ['de' => $config->target('de')]);

        expect($report?->created)->toBe(1);
        expect(is_file($this->directory . '/languages/themes/test-theme-de_DE.l10n.php'))->toBeTrue();
        expect(is_file($this->directory . '/languages/themes/test-theme-fr_FR.l10n.php'))->toBeFalse();
        expect(implode("\n", $this->output->lines))->toContain('de: post 1')->not->toContain('fr:');
    });

    it('translates the strings and skips the content without a multilingual plugin', function () {
        $GLOBALS['pll_stub_languages'] = [];

        expect($this->run->run(Budget::unlimited(), $this->output))->toBeNull();
        expect($this->output->lines)
            ->toContain(
                'Warning: Content skipped: No multilingual plugin is active. Translating content needs Polylang.',
            );
        expect(is_file($this->directory . '/languages/themes/test-theme-fr_FR.l10n.php'))->toBeTrue();
    });

    it('stops at once when the time budget is spent', function () {
        $report = $this->run->run(Budget::spent(), $this->output);

        expect($report?->stopped)->toBeTrue();
        expect($this->output->lines)
            ->toContain('Warning: fr: the time budget ended the run. Run the command again for the rest.');
        expect($report->created)->toBe(0);
    });

    it('does nothing while another run holds the lock', function () {
        new RunLock()->acquire(time());

        expect($this->run->run(Budget::unlimited(), $this->output))->toBeNull();
        expect($this->output->lines)->toBe(['Warning: Another translation run is in progress. Nothing was done.']);
        expect(is_dir($this->directory . '/languages'))->toBeFalse();
    });
});

describe('TranslationRun run with terms', function () {
    it('translates the terms before the content', function () {
        $GLOBALS['wp_stub_term_objects'] = [];
        $GLOBALS['wp_stub_term_meta'] = [];
        $GLOBALS['wp_stub_public_taxonomies'] = ['genre'];
        $GLOBALS['pll_stub_insert_term'] = 50;
        $term = termFixture(5, 'Gardens', '', 0, 'genre');
        termFixture(50, '[fr] Gardens', '', 0, 'genre');
        $GLOBALS['pll_stub_term_translations'][5] = ['en' => 5];
        $GLOBALS['wp_stub_terms'] = ['genre' => [$term]];

        $report = $this->run->run(Budget::unlimited(), $this->output);

        expect($report?->created)->toBe(2);

        $lines = array_values(array_filter($this->output->lines, static fn(string $line): bool => str_contains(
            $line,
            'created',
        )));

        expect($lines)->toBe(['fr: term 5 "Gardens" (genre) created.', 'fr: post 1 "Title" (page) created.']);
    });
});

describe('TranslationRun menus', function () {
    beforeEach(function () {
        $GLOBALS['wp_stub_registered_menus'] = ['header' => 'Header', 'footer' => 'Footer'];
        $GLOBALS['wp_stub_menus'] = [1 => menuTerm(1, 'Main menu')];
        $GLOBALS['polylang'] = (object) ['options' => new Studiometa\Foehn\Translate\Tests\Support\FakePolylangOptions([
            'nav_menus' => ['theme' => ['header' => ['en' => 1]]],
        ])];
        menuItem(1, 1, ['post_title' => 'Home']);
    });

    it('gives the locations that have a menu in the source language', function () {
        expect($this->run->menuSources())->toBe(['header']);
        expect($this->run->menuSources('header'))->toBe(['header']);
        expect($this->run->menuSources('footer'))->toBe([]);
    });

    it('finds the locations of the theme in the options of Polylang when the theme registers none', function () {
        // A theme that registers its locations on admin_init: WP-CLI does not fire it.
        $GLOBALS['wp_stub_registered_menus'] = [];
        $GLOBALS['wp_stub_menus'][2] = menuTerm(2, 'Footer menu');
        $GLOBALS['polylang']->options->values['nav_menus']['theme']['footer']['en'] = 2;
        $GLOBALS['polylang']->options->values['nav_menus']['other-theme']['sidebar']['en'] = 3;

        expect($this->run->menuSources())->toBe(['header', 'footer']);
        expect($this->run->menuSources('footer'))->toBe(['footer']);
    });

    it('finds the locations that WordPress assigned a menu to, when Polylang stores none', function () {
        $GLOBALS['wp_stub_registered_menus'] = [];
        $GLOBALS['polylang'] = (object) ['options' => new Studiometa\Foehn\Translate\Tests\Support\FakePolylangOptions([])];
        $GLOBALS['wp_stub_nav_menu_locations'] = ['header' => 1];

        expect($this->run->menuSources())->toBe(['header']);
    });

    it('leaves out the locations that Polylang makes for a language', function () {
        $GLOBALS['wp_stub_registered_menus'] = ['header' => 'Header'];
        $GLOBALS['wp_stub_nav_menu_locations'] = ['header' => 1, 'header___de' => 2, 'footer___fr' => 3];
        $GLOBALS['polylang']->options->values['nav_menus']['theme']['header___de']['en'] = 2;

        expect($this->run->menuSources())->toBe(['header']);
    });

    it('reads no location from a Polylang that has no options', function () {
        $GLOBALS['wp_stub_registered_menus'] = [];
        $GLOBALS['polylang'] = (object) [];

        expect($this->run->menuSources())->toBe([]);
    });

    it('refuses a location that the theme does not register', function () {
        expect(fn() => $this->run->menuSources('sidebar'))
            ->toThrow(
                InvalidArgumentException::class,
                'The theme has no menu location "sidebar". Its locations: header, footer.',
            );
    });

    it('needs a multilingual plugin that writes translations', function () {
        $GLOBALS['pll_stub_languages'] = [];

        expect(fn() => $this->run->menuSources())
            ->toThrow(InvalidArgumentException::class, 'No multilingual plugin is active.');
    });

    it('translates menus and gives their status by location and language', function () {
        $targets = $this->config->targets();

        expect($this->run->menuStatuses($targets, ['header']))->toBe(['header' => ['fr' => Status::Untranslated]]);

        $report = $this->run->menus($targets, ['header'], 0, Budget::unlimited(), $this->output);

        expect($report->created)->toBe(1);
        expect($this->output->lines)->toContain('fr: menu header "Main menu" created as menu 201.');
        expect($this->run->menuStatuses($targets, ['header']))->toBe(['header' => ['fr' => Status::Translated]]);
    });

    it('does not translate menus while another run holds the lock', function () {
        new RunLock()->acquire(time());

        $report = $this->run->menus($this->config->targets(), ['header'], 0, Budget::unlimited(), $this->output);

        expect($report->locked)->toBeTrue();
    });

    it('warns about the items that are left out, and writes no menu when none is left', function () {
        runPost(5);
        $draft = runPost(105);
        $draft->post_status = 'draft';
        $GLOBALS['pll_stub_post_translations'][5] = $GLOBALS['pll_stub_post_translations'][105] = ['en' => 5, 'fr' => 105];
        $GLOBALS['wp_stub_menus'][2] = menuTerm(2, 'Draft menu');
        $GLOBALS['polylang']->options->values['nav_menus']['theme']['footer']['en'] = 2;
        menuItem(2, 20, ['type' => 'post_type', 'object' => 'page', 'object_id' => 5, 'post_title' => 'Draft page']);
        menuItem(2, 21, ['type' => 'post_type', 'object' => 'page', 'object_id' => 5, 'post_title' => '']);

        $report = $this->run->menus($this->config->targets(), ['footer'], 0, Budget::unlimited(), $this->output);

        expect([$report->created, $report->skipped])->toBe([0, 1]);
        expect($report->summary())->toBe('0 created, 0 updated, 0 up to date, 0 edited by a person, 0 not managed by Føhn, 0 failed, 1 skipped.');
        expect($this->output->lines)->toBe([
            'Warning: fr: menu footer: the item "Draft page" is left out, because its target has no published translation.',
            'Warning: fr: menu footer: the item "Title" is left out, because its target has no published translation.',
            'Warning: fr: menu footer: no item has a published translation, so no menu was written.',
        ]);
        expect(wp_stub_get_calls('wp_create_nav_menu'))->toBe([]);
        expect($this->run->menuStatuses($this->config->targets(), ['footer']))->toBe(['footer' => ['fr' => Status::Untranslated]]);
    });

    it('names the texts that stay in the source language, and lists them in the status', function () {
        $this->source->post_title = 'By %s';
        $this->source->post_content = '<p>Hello {name}</p>';
        $engine = new Studiometa\Foehn\Translate\Tests\Support\RecordingTranslator(
            static fn(string $text): string => str_contains($text, 'By') ? 'sans' : '[fr] ' . $text,
        );
        $run = new Studiometa\Foehn\Translate\Run\TranslationRun(
            $this->config,
            new Studiometa\Foehn\Translate\Drivers\Translators(['fake' => $engine]),
            new Studiometa\Foehn\Translate\Content\FoehnBlocks(translateDiscoveryRunner()),
        );

        $run->content($this->config->targets(), [$this->source], 0, Budget::unlimited(), $this->output);

        expect($this->output->lines)->toContain(
            'Warning: fr: 1 text kept in the source language: the translation changed its placeholders or its tags.',
        );
        expect($this->output->lines)->toContain('fr: kept in the source language: "By %s" (a placeholder is lost).');
        expect($run->keptInSource($this->config->targets()))->toBe([
            'fr' => [['source' => 'By %s', 'translation' => 'sans', 'reason' => 'a placeholder is lost']],
        ]);

        // A translation in the memory ends the list.
        new Studiometa\Foehn\Translate\Memory\TranslationMemory($this->config->memoryDirectory())->put(
            'en',
            'fr',
            Studiometa\Foehn\Translate\Format::Text,
            'By %s',
            'Par %s',
            'human',
            '',
        );

        expect($run->keptInSource($this->config->targets()))->toBe(['fr' => []]);
    });

    it('names at most ten texts of a language', function () {
        foreach (range(1, 12) as $number) {
            menuItem(1, 100 + $number, ['post_title' => 'Link ' . $number . ' %s']);
        }

        $engine = new Studiometa\Foehn\Translate\Tests\Support\RecordingTranslator(static fn(): string => 'sans');
        $run = new Studiometa\Foehn\Translate\Run\TranslationRun(
            $this->config,
            new Studiometa\Foehn\Translate\Drivers\Translators(['fake' => $engine]),
            new Studiometa\Foehn\Translate\Content\FoehnBlocks(translateDiscoveryRunner()),
        );

        $run->menus($this->config->targets(), ['header'], 0, Budget::unlimited(), $this->output);

        $kept = array_filter($this->output->lines, static fn(string $line): bool => str_contains($line, ': kept in the source language: "'));

        expect(count($kept))->toBe(10);
        expect($this->output->lines)->toContain('fr: and 2 more. "wp foehn-translate status" lists them all.');
    });
});

describe('TranslationRun options', function () {
    it('counts a setting that cannot be written as failed, and says so', function () {
        Studiometa\Foehn\Settings\Settings::register(
            'texts',
            ['banner' => Studiometa\Foehn\Settings\Setting::string(translatable: true)],
            stdClass::class,
        );
        $GLOBALS['wp_stub_options']['banner'] = 'Hello';
        $GLOBALS['wp_stub_failing_options'] = ['banner_fr'];

        $report = $this->run->options(
            $this->config->targets(),
            ['setting:banner'],
            0,
            Budget::unlimited(),
            $this->output,
        );

        expect($report->failed)->toBe(1);
        expect($report->created)->toBe(0);
        expect($this->output->lines)
            ->toContain('Warning: fr: option setting:banner failed: the translation could not be written.');

        unset($GLOBALS['wp_stub_failing_options']);
        Studiometa\Foehn\Settings\Settings::clear();
    });
});
