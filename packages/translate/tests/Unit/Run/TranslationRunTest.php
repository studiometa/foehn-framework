<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Content\ContentMeta;
use Studiometa\Foehn\Translate\Content\ContentTranslator;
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
        ContentMeta::DIGEST => $edited ? 'other' : ContentMeta::digest($french->post_title, $french->post_content, $french->post_excerpt),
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
        expect($this->output->lines)->toBe(['fr: post 1 created.']);
        expect(wp_stub_get_calls('wp_insert_post')[0]['args']['postarr']['post_title'])->toBe('[fr] Title');
        expect($GLOBALS['wp_stub_options'][RunLock::OPTION] ?? null)->toBeNull();
    });

    it('updates the translation of a post whose source changed', function () {
        runFrenchTranslation($this->source, 'old');

        $report = $this->run->content($this->config->targets(), [$this->source], 0, Budget::unlimited(), $this->output);

        expect([$report->created, $report->updated])->toBe([0, 1]);
        expect($this->output->lines)->toBe(['fr: post 1 updated.']);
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

    it('stops at the limit of translations', function () {
        $other = runPost(3);
        $GLOBALS['pll_stub_post_translations'][3] = ['en' => 3];

        $report = $this->run->content($this->config->targets(), [$this->source, $other], 1, Budget::unlimited(), $this->output);

        expect([$report->created, $report->stopped])->toBe([1, true]);
        expect($this->output->lines[1])->toBe('Warning: The limit of 1 translations is reached. Run the command again for the rest.');
    });

    it('stops when the time budget is spent', function () {
        $report = $this->run->content($this->config->targets(), [$this->source], 0, Budget::spent(), $this->output);

        expect([$report->created, $report->stopped])->toBe([0, true]);
        expect($this->output->lines)->toBe(['Warning: The time budget ended the run. Run the command again for the rest.']);
    });

    it('counts a post that WordPress did not save and goes on', function () {
        $GLOBALS['wp_stub_insert_post'] = new WP_Error('db', 'No database.');

        $report = $this->run->content($this->config->targets(), [$this->source], 0, Budget::unlimited(), $this->output);

        expect($report->failed)->toBe(1);
        expect($this->output->lines[0])->toStartWith('Warning: fr: post 1 failed: WordPress did not save the translation of post 1 into "fr"');
    });

    it('skips a language whose driver is unknown', function () {
        $config = new TranslationConfig(languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'nope']], directory: $this->directory);

        $report = translateRun($config)->content($config->targets(), [$this->source], 0, Budget::unlimited(), $this->output);

        expect($report->created)->toBe(0);
        expect($this->output->lines[0])->toStartWith('Warning: fr: failed: Unknown driver "nope"');
    });

    it('skips a language whose engine is not available', function () {
        $config = new TranslationConfig(languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'bergamot']], directory: $this->directory);

        $report = translateRun($config)->content($config->targets(), [$this->source], 0, Budget::unlimited(), $this->output);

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

describe('TranslationRun run', function () {
    it('has nothing to do without a language', function () {
        $run = translateRun(new TranslationConfig(directory: $this->directory));

        expect($run->run(Budget::unlimited(), $this->output))->toBeNull();
        expect($this->output->lines)->toBe(['Warning: TranslationConfig has no language: there is nothing to translate.']);
    });

    it('translates the strings, then the content', function () {
        $report = $this->run->run(Budget::unlimited(), $this->output);

        expect($report?->created)->toBe(1);
        expect(is_file($this->directory . '/languages/themes/test-theme-fr_FR.l10n.php'))->toBeTrue();
        expect($this->output->lines)->toContain('fr: post 1 created.');
        expect($GLOBALS['wp_stub_options'][RunLock::OPTION] ?? null)->toBeNull();
    });

    it('translates the strings and skips the content without a multilingual plugin', function () {
        $GLOBALS['pll_stub_languages'] = [];

        expect($this->run->run(Budget::unlimited(), $this->output))->toBeNull();
        expect($this->output->lines)->toContain('Warning: Content skipped: No multilingual plugin is active. Translating content needs Polylang.');
        expect(is_file($this->directory . '/languages/themes/test-theme-fr_FR.l10n.php'))->toBeTrue();
    });

    it('stops at once when the time budget is spent', function () {
        $report = $this->run->run(Budget::spent(), $this->output);

        expect($report?->stopped)->toBeTrue();
        expect($this->output->lines)->toContain('Warning: fr: the time budget ended the run. Run the command again for the rest.');
        expect($report->created)->toBe(0);
    });

    it('does nothing while another run holds the lock', function () {
        new RunLock()->acquire(time());

        expect($this->run->run(Budget::unlimited(), $this->output))->toBeNull();
        expect($this->output->lines)->toBe(['Warning: Another translation run is in progress. Nothing was done.']);
        expect(is_dir($this->directory . '/languages'))->toBeFalse();
    });
});
