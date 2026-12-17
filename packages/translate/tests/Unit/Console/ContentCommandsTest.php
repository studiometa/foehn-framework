<?php

declare(strict_types=1);

use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Console\ContentCommand;
use Studiometa\Foehn\Translate\Console\MenusCommand;
use Studiometa\Foehn\Translate\Tests\Support\FakePolylangOptions;
use Studiometa\Foehn\Translate\Console\RunCommand;
use Studiometa\Foehn\Translate\Console\StatusCommand;
use Studiometa\Foehn\Translate\Console\TermsCommand;
use Studiometa\Foehn\Translate\Content\ContentMeta;
use Studiometa\Foehn\Translate\Review\ReviewItems;
use Studiometa\Foehn\Translate\Run\RunLock;

function commandPost(int $id, string $type = 'page'): WP_Post
{
    $post = new WP_Post();
    $post->ID = $id;
    $post->post_type = $type;
    $post->post_title = 'Title ' . $id;
    $post->post_content = '<p>Body</p>';
    $GLOBALS['wp_stub_posts'][$id] = $post;
    $GLOBALS['pll_stub_post_translations'][$id] = ['en' => $id];

    return $post;
}

beforeEach(function () {
    wp_stub_reset();
    menuStubsReset();
    $this->wpdb = $GLOBALS['wpdb'] ?? null;
    $GLOBALS['wpdb'] = migrationLockDatabase();
    $GLOBALS['wp_stub_posts'] = [];
    $GLOBALS['wp_stub_post_meta'] = [];
    $GLOBALS['pll_stub_languages'] = ['en' => 'English', 'fr' => 'Français'];

    $this->directory = translateTempDirectory();
    $this->config = new TranslationConfig(
        languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'fake']],
        directory: $this->directory . '/languages',
    );
    $this->empty = new TranslationConfig(directory: $this->directory . '/languages');
    $GLOBALS['wp_stub_stylesheet_directory'] = $this->directory . '/theme';
    mkdir($this->directory . '/theme', 0o777, true);
    file_put_contents($this->directory . '/theme/Hooks.php', "<?php __('Hello', 'test-theme');");

    $this->source = commandPost(1);
    $GLOBALS['wp_stub_get_posts'] = [$this->source];
    // The translation that WordPress would create.
    commandPost(100);

    $this->content = fn(TranslationConfig $config, array $args = []) => new ContentCommand(new WpCli(), $config, translateRun($config))([], $args);
    $this->terms = fn(TranslationConfig $config, array $args = []) => new TermsCommand(new WpCli(), $config, translateRun($config))([], $args);
    $GLOBALS['wp_stub_term_objects'] = [];
    $GLOBALS['wp_stub_term_meta'] = [];
    $GLOBALS['wp_stub_public_taxonomies'] = ['genre'];
    unset($GLOBALS['pll_stub_insert_term']);
    $this->term = termFixture(5, 'Gardens', '', 0, 'genre');
    // The term that Polylang would create.
    termFixture(100, '[fr] Gardens', '', 0, 'genre');
    $GLOBALS['pll_stub_term_translations'][5] = ['en' => 5];
    $GLOBALS['wp_stub_terms'] = ['genre' => [$this->term]];
    $this->menusCommand = fn(TranslationConfig $config, array $args = []) => new MenusCommand(new WpCli(), $config, translateRun($config))([], $args);
    $this->status = fn(TranslationConfig $config, array $args = []) => new StatusCommand(new WpCli(), $config, translateRun($config), new \Studiometa\Foehn\Translate\Review\ReviewItems($config, new \Studiometa\Foehn\Translate\Review\Reviews($config)))([], $args);
    $this->runCommand = fn(TranslationConfig $config, array $args = []) => new RunCommand(new WpCli(), $config, translateRun($config))([], $args);
});

afterEach(function () {
    $GLOBALS['wpdb'] = $this->wpdb;
    unset($GLOBALS['wp_stub_stylesheet_directory'], $GLOBALS['wp_stub_get_posts']);
    translateRemoveDirectory($this->directory);
});

describe('ContentCommand', function () {
    it('warns when the config has no language', function () {
        ($this->content)($this->empty);

        expect(translateCliMessages('warning'))->toBe(['TranslationConfig has no language: there is nothing to translate.']);
    });

    it('gives the error when the content cannot be translated', function () {
        $GLOBALS['pll_stub_languages'] = [];

        ($this->content)($this->config);

        expect(translateCliMessages('error')[0])->toContain('No multilingual plugin is active');
        expect(translateCliMessages('success'))->toBe([]);
    });

    it('gives the error of a language that is not in the config', function () {
        ($this->content)($this->config, ['language' => 'es']);

        expect(translateCliMessages('error')[0])->toContain('The language "es" is not in TranslationConfig::$languages');
    });

    it('gives the error of a post type that is not translated', function () {
        $GLOBALS['pll_stub_untranslated_post_types'] = ['book'];

        ($this->content)($this->config, ['post-type' => 'book']);

        expect(translateCliMessages('error')[0])->toContain('The post type "book" is not translated');
    });

    it('translates the posts and writes the report', function () {
        ($this->content)($this->config, ['post-type' => 'page', 'language' => 'fr', 'ids' => '1,x,0,3', 'limit' => '5']);

        expect(wp_stub_get_calls('get_posts')[0]['args']['args']['post__in'])->toBe([1, 3]);
        expect(translateCliMessages('log'))->toBe(['1 post in the source language.', 'fr: post 1 "Title 1" (page) created.']);
        expect(translateCliMessages('success'))->toBe(['1 created, 0 updated, 0 up to date, 0 edited by a person, 0 not managed by Føhn, 0 failed.']);
    });

    it('translates again with --retranslate, and needs --ids for it', function () {
        ($this->content)($this->config, ['retranslate' => true]);

        expect(translateCliMessages('error'))->toBe(['--retranslate needs --ids: translate again only the posts that you choose.']);
        expect(translateCliMessages('success'))->toBe([]);

        $GLOBALS['wp_stub_calls'] = [];
        ($this->content)($this->config, ['retranslate' => true, 'ids' => '1']);

        expect(translateCliMessages('error'))->toBe([]);
        expect(translateCliMessages('success'))->toBe(['1 created, 0 updated, 0 up to date, 0 edited by a person, 0 not managed by Føhn, 0 failed.']);
    });

    it('warns that --retranslate skips a translation that Føhn did not write', function () {
        commandPost(100);
        $GLOBALS['pll_stub_post_translations'][1] = $GLOBALS['pll_stub_post_translations'][100] = ['en' => 1, 'fr' => 100];

        ($this->content)($this->config, ['retranslate' => true, 'ids' => '1', 'language' => 'fr']);

        expect(wp_stub_get_calls('wp_update_post'))->toBe([]);
        expect(translateCliMessages('warning'))->toBe([
            '1 translation(s) were not written by Føhn. --retranslate never overwrites them: it translates again only the ones that a person changed.',
        ]);
        expect(translateCliMessages('success'))->toBe(['0 created, 0 updated, 0 up to date, 0 edited by a person, 1 not managed by Føhn, 0 failed.']);
    });

    it('says posts in the plural', function () {
        $GLOBALS['wp_stub_get_posts'] = [$this->source, commandPost(3)];

        ($this->content)($this->config, ['limit' => '1']);

        expect(translateCliMessages('log')[0])->toBe('2 posts in the source language.');
        expect(translateCliMessages('warning'))->toBe(['The limit of 1 translations is reached. Run the command again for the rest.']);
    });

    it('does not write a report while another run holds the lock', function () {
        new RunLock()->acquire(time());

        ($this->content)($this->config);

        expect(translateCliMessages('warning'))->toBe(['Another translation run is in progress. Nothing was done.']);
        expect(translateCliMessages('success'))->toBe([]);
    });
});

describe('StatusCommand', function () {
    it('warns when the config has no language', function () {
        ($this->status)($this->empty);

        expect(translateCliMessages('warning'))->toBe(['TranslationConfig has no language: there is nothing to translate.']);
    });

    it('gives the error when there is no multilingual plugin', function () {
        $GLOBALS['pll_stub_languages'] = [];

        ($this->status)($this->config);

        expect(translateCliMessages('error'))->toBe(['No multilingual plugin is active.']);
    });

    it('shows the status of the posts and lists the outdated ones', function () {
        $french = commandPost(100);
        $GLOBALS['pll_stub_post_translations'][1] = $GLOBALS['pll_stub_post_translations'][100] = ['en' => 1, 'fr' => 100];
        $GLOBALS['wp_stub_post_meta'][100] = [
            ContentMeta::DIGEST => ContentMeta::digest($french->post_title, $french->post_content, $french->post_excerpt),
            ContentMeta::SOURCE_DIGEST => 'old',
        ];
        $GLOBALS['wp_stub_get_posts'] = [$this->source];

        ($this->status)($this->config, ['post-type' => 'page']);

        $table = wp_stub_get_calls('wp_cli_table')[0]['args'];

        expect($table['fields'])->toBe(['language', 'untranslated', 'translated', 'outdated', 'edited', 'unmanaged']);
        expect($table['items'])->toBe([['language' => 'fr', 'untranslated' => 0, 'translated' => 0, 'outdated' => 1, 'edited' => 0, 'unmanaged' => 0]]);
        expect(translateCliMessages('log'))->toBe(['1 post in the source language.', 'fr outdated: 1']);
    });

    it('does not list outdated posts when there is none, and says posts in the plural', function () {
        $GLOBALS['wp_stub_get_posts'] = [$this->source, commandPost(3)];

        ($this->status)($this->config);

        expect(translateCliMessages('log'))->toBe(['2 posts in the source language.', '1 term in the source language.', '0 options in the source language.']);
    });
});

describe('StatusCommand kept in the source language', function () {
    it('lists the texts that stay in the source language, in the whole view only', function () {
        $kept = new Studiometa\Foehn\Translate\Memory\KeptInSource($this->config->memoryDirectory());
        $texts = array_map(
            static fn(int $number): array => ['source' => 'Text ' . $number . ' %s', 'translation' => 'sans', 'reason' => 'the placeholders differ'],
            range(1, 52),
        );
        $kept->record('en', 'fr', Studiometa\Foehn\Translate\Format::Text, $texts);

        ($this->status)($this->config, ['post-type' => 'page']);

        expect(implode("\n", translateCliMessages('log')))->not->toContain('kept in the source language');

        $GLOBALS['wp_stub_calls'] = [];
        ($this->status)($this->config);

        $log = translateCliMessages('log');

        expect($log)->toContain('fr: 52 texts kept in the source language, because the translation of the engine failed the checks. Write their translation, or change the source text.');
        expect($log)->toContain('  "Text 1 %s" (the placeholders differ)');
        expect($log)->toContain('  and 2 more.');
        expect(count(array_filter($log, static fn(string $line): bool => str_starts_with($line, '  "Text '))))->toBe(50);
    });

    it('says one text in the singular, and nothing when no text is kept', function () {
        ($this->status)($this->config);

        expect(implode("\n", translateCliMessages('log')))->not->toContain('kept in the source language');

        $kept = new Studiometa\Foehn\Translate\Memory\KeptInSource($this->config->memoryDirectory());
        $kept->record('en', 'fr', Studiometa\Foehn\Translate\Format::Html, [['source' => '<b>One</b>', 'translation' => 'x', 'reason' => 'the HTML tags differ']]);
        $GLOBALS['wp_stub_calls'] = [];
        ($this->status)($this->config);

        expect(translateCliMessages('log'))->toContain('fr: 1 text kept in the source language, because the translation of the engine failed the checks. Write their translation, or change the source text.');
    });
});

describe('StatusCommand --review', function () {
    it('lists the translations that need a person', function () {
        reviewMachine();
        reviewMachineTerm();
        $GLOBALS['wp_stub_get_posts'] = [$GLOBALS['wp_stub_posts'][1]];
        $GLOBALS['wp_stub_terms'] = ['genre' => [$GLOBALS['wp_stub_term_objects'][5]]];

        ($this->status)($this->config, ['review' => true]);

        expect(translateCliMessages('log'))->toBe([
            '2 translations need a person.',
            '',
            'Posts (1)',
            '  fr  post 100  "[fr] Source"  machine translation, not approved  http://example.com/wp/wp-admin/post.php?post=100&action=edit',
            '',
            'Terms (1)',
            '  fr  genre 200  "[fr] Gardens"  machine translation, not approved  http://example.com/wp/wp-admin/term.php?taxonomy=genre&tag_ID=200',
        ]);
        expect(wp_stub_get_calls('wp_cli_table'))->toBe([]);
    });

    it('tells the command that translates again a post or a term that a person changed and whose source changed', function () {
        reviewMachine(edited: true, outdated: true);
        reviewMachineTerm(edited: true, outdated: true);
        $GLOBALS['wp_stub_get_posts'] = [$GLOBALS['wp_stub_posts'][1]];
        $GLOBALS['wp_stub_terms'] = ['genre' => [$GLOBALS['wp_stub_term_objects'][5]]];

        ($this->status)($this->config, ['review' => true]);

        $lines = translateCliMessages('log');

        expect($lines[0])->toBe('2 translations need a person.');
        expect($lines[3])->toContain('edited and outdated');
        // The hint is under the items of its group.
        expect(array_slice($lines, 4, 1))->toBe([
            '  To translate again with the edits of the person: wp foehn-translate content --ids=1 --language=fr --retranslate',
        ]);
        expect(end($lines))->toBe(
            '  To translate again with the edits of the person: wp foehn-translate terms --ids=5 --language=fr --retranslate',
        );
    });

    it('gives no command for a machine translation', function () {
        reviewMachine();
        $GLOBALS['wp_stub_get_posts'] = [$GLOBALS['wp_stub_posts'][1]];

        ($this->status)($this->config, ['review' => true, 'post-type' => 'page']);

        expect(translateCliMessages('log'))->toBe([
            '1 translation needs a person.',
            '',
            'Posts (1)',
            '  fr  post 100  "[fr] Source"  machine translation, not approved  http://example.com/wp/wp-admin/post.php?post=100&action=edit',
        ]);
    });

    it('says when nothing needs a person, and reads one post type', function () {
        reviewMachine();
        $GLOBALS['wp_stub_get_posts'] = [$GLOBALS['wp_stub_posts'][1]];
        $GLOBALS['wp_stub_post_meta'][100][ContentMeta::REVIEWED] = ContentMeta::digest('[fr] Source', 'Body 100', '');

        ($this->status)($this->config, ['review' => true, 'post-type' => 'page']);

        expect(translateCliMessages('success'))->toBe(['No translation needs a person.']);
    });

    it('says translation in the singular', function () {
        reviewMachine();
        $GLOBALS['wp_stub_get_posts'] = [$GLOBALS['wp_stub_posts'][1]];

        ($this->status)($this->config, ['review' => true, 'post-type' => 'page']);

        expect(translateCliMessages('log'))->toBe([
            '1 translation needs a person.',
            '',
            'Posts (1)',
            '  fr  post 100  "[fr] Source"  machine translation, not approved  http://example.com/wp/wp-admin/post.php?post=100&action=edit',
        ]);
    });

    it('lists a menu that a person changed and whose source changed since', function () {
        menuCommandFixture(false);
        ($this->menusCommand)($this->config);

        ($this->status)($this->config, ['review' => true]);

        expect(translateCliMessages('success')[1])->toBe('No translation needs a person.');

        $GLOBALS['wp_stub_menus'][201]->name = 'Mine';
        $GLOBALS['wp_stub_menu_items'][1][1]->post_title = 'Start';
        $GLOBALS['wp_stub_calls'] = [];

        ($this->status)($this->config, ['review' => true]);

        expect(translateCliMessages('log'))->toBe([
            '1 translation needs a person.',
            '',
            'Menus (1)',
            '  fr  menu 201  "Mine"  edited and outdated  http://example.com/wp/wp-admin/nav-menus.php?action=edit&menu=201',
        ]);
    });

    it('gives the items to a machine with --format', function () {
        reviewMachine();
        $GLOBALS['wp_stub_get_posts'] = [$GLOBALS['wp_stub_posts'][1]];

        ($this->status)($this->config, ['review' => true, 'post-type' => 'page', 'format' => 'json']);

        $table = wp_stub_get_calls('wp_cli_table')[0]['args'];

        expect($table['format'])->toBe('json');
        expect($table['fields'])->toBe(['type', 'language', 'id', 'title', 'review', 'edit', 'source', 'command']);
        expect(array_column($table['items'], 'review'))->toBe(['machine']);
        expect(translateCliMessages('log'))->toBe([]);
    });

    it('gives the error of a format that WP-CLI does not know here', function () {
        ($this->status)($this->config, ['review' => true, 'format' => 'xml']);

        expect(translateCliMessages('error'))->toBe(['The format "xml" is not known. Use table, json, csv, yaml, count.']);
        expect(wp_stub_get_calls('wp_cli_table'))->toBe([]);
    });

    it('prints an option on one line', function () {
        expect(ReviewItems::line([
            'type' => 'setting',
            'language' => 'fr',
            'id' => 'setting:banner',
            'title' => 'setting:banner',
            'review' => 'edited_outdated',
            'edit' => '',
            'source' => 0,
            'command' => '',
        ]))->toBe('fr  option setting:banner  edited and outdated');
    });

    it('gives the error of a taxonomy that is not translated', function () {
        $GLOBALS['pll_stub_untranslated_taxonomies'] = ['genre'];

        ($this->status)($this->config, ['review' => true, 'taxonomy' => 'genre']);

        expect(translateCliMessages('error')[0])->toContain('genre');
    });
});

describe('The option --language', function () {
    beforeEach(function () {
        $GLOBALS['pll_stub_languages']['de'] = 'Deutsch';
        $this->both = new TranslationConfig(
            languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'fake'], 'de' => ['locale' => 'de_DE', 'driver' => 'fake']],
            directory: $this->directory . '/languages',
        );
    });

    it('limits the status of the posts to the given language', function () {
        ($this->status)($this->both, ['language' => 'de', 'post-type' => 'page']);

        $table = wp_stub_get_calls('wp_cli_table')[0]['args'];

        expect(array_column($table['items'], 'language'))->toBe(['de']);
    });

    it('limits the status of the terms, the options and the menus to the given language', function () {
        ($this->status)($this->both, ['language' => 'de']);

        $languages = [];

        foreach (wp_stub_get_calls('wp_cli_table') as $call) {
            array_push($languages, ...array_column($call['args']['items'], 'language'));
        }

        expect($languages)->not->toBe([])->and(array_unique($languages))->toBe(['de']);
    });

    it('limits the review to the given language', function () {
        reviewMachine();
        $GLOBALS['wp_stub_get_posts'] = [$GLOBALS['wp_stub_posts'][1]];

        ($this->status)($this->both, ['review' => true, 'language' => 'de']);

        expect(translateCliMessages('success'))->toBe(['No translation needs a person.']);

        ($this->status)($this->both, ['review' => true, 'language' => 'fr', 'post-type' => 'page']);

        expect(translateCliMessages('log')[0])->toBe('1 translation needs a person.');
    });

    it('gives the error of a language that is not in the config, for the status and the run', function () {
        ($this->status)($this->both, ['language' => 'xx']);
        ($this->runCommand)($this->both, ['language' => 'xx']);

        expect(translateCliMessages('error'))->toHaveCount(2);
        expect(translateCliMessages('error')[1])->toContain('The language "xx" is not in TranslationConfig::$languages');
        expect(translateCliMessages('success'))->toBe([]);
    });

    it('limits the run to the given language, in each step', function () {
        ($this->runCommand)($this->both, ['language' => 'de']);

        expect(is_file($this->directory . '/languages/themes/test-theme-de_DE.l10n.php'))->toBeTrue();
        expect(is_file($this->directory . '/languages/themes/test-theme-fr_FR.l10n.php'))->toBeFalse();

        $lines = implode("\n", translateCliMessages('log'));

        expect($lines)->toContain('de: term 5')->toContain('de: post 1')->not->toContain('fr:');
    });
});

describe('The review lines', function () {
    it('group the items and keep the commands under their group', function () {
        $row = static fn(string $type, string $id, string $review, string $command = '', int $source = 0): array => [
            'type' => $type,
            'language' => 'de',
            'id' => $id,
            'title' => 'T ' . $id,
            'review' => $review,
            'edit' => $type === 'menu' ? '' : 'https://example.test/edit/' . $id,
            'source' => $source,
            'command' => $command,
        ];
        $rows = [
            $row('setting', 'setting:banner', 'edited_outdated'),
            $row('menu', '12', 'edited_outdated'),
            $row('category', '53', 'edited_outdated', 'terms', 5),
            $row('post', '89', 'edited_outdated', 'content', 34),
            $row('post', '90', 'machine'),
        ];

        expect(ReviewItems::report($rows))->toBe([
            '',
            'Posts (2)',
            '  de  post 89  "T 89"  edited and outdated  https://example.test/edit/89',
            '  de  post 90  "T 90"  machine translation, not approved  https://example.test/edit/90',
            '  To translate again with the edits of the person: wp foehn-translate content --ids=34 --language=de --retranslate',
            '',
            'Terms (1)',
            '  de  category 53  "T 53"  edited and outdated  https://example.test/edit/53',
            '  To translate again with the edits of the person: wp foehn-translate terms --ids=5 --language=de --retranslate',
            '',
            'Menus (1)',
            '  de  menu 12  "T 12"  edited and outdated',
            '',
            'Options (1)',
            '  de  option T setting:banner  edited and outdated  https://example.test/edit/setting:banner',
        ]);
    });
});

describe('RunCommand', function () {
    it('translates the strings and the content with the time limit of the command', function () {
        ($this->runCommand)($this->config, ['time-limit' => '60']);

        expect(translateCliMessages('success'))->toBe(['2 created, 0 updated, 0 up to date, 0 edited by a person, 0 not managed by Føhn, 0 failed.']);
        expect(is_file($this->directory . '/languages/themes/test-theme-fr_FR.l10n.php'))->toBeTrue();
    });

    it('uses the time budget of the config, and writes no report when the content was skipped', function () {
        $GLOBALS['pll_stub_languages'] = [];

        ($this->runCommand)($this->config);

        expect(translateCliMessages('success'))->toBe([]);
        expect(translateCliMessages('warning')[0])->toStartWith('Content skipped');
    });

    it('takes a negative time limit as no limit', function () {
        ($this->runCommand)($this->config, ['time-limit' => '-5']);

        expect(translateCliMessages('success'))->toHaveCount(1);
    });
});

describe('TermsCommand', function () {
    it('translates again with --retranslate, and needs --ids for it', function () {
        ($this->terms)($this->config, ['retranslate' => true]);

        expect(translateCliMessages('error'))->toBe(['--retranslate needs --ids: translate again only the terms that you choose.']);

        $GLOBALS['wp_stub_calls'] = [];
        $GLOBALS['pll_stub_insert_term'] = 100;
        ($this->terms)($this->config, ['retranslate' => true, 'ids' => '5,x']);

        expect(translateCliMessages('error'))->toBe([]);
        expect(translateCliMessages('success'))->toBe(['1 created, 0 updated, 0 up to date, 0 edited by a person, 0 not managed by Føhn, 0 failed.']);
    });

    it('warns that --retranslate skips a translation that Føhn did not write', function () {
        $GLOBALS['pll_stub_term_translations'][5] = ['en' => 5, 'fr' => 100];

        ($this->terms)($this->config, ['retranslate' => true, 'ids' => '5', 'language' => 'fr']);

        expect(wp_stub_get_calls('wp_update_term'))->toBe([]);
        expect(translateCliMessages('warning'))->toBe([
            '1 translation(s) were not written by Føhn. --retranslate never overwrites them: it translates again only the ones that a person changed.',
        ]);
    });

    it('warns when the config has no language', function () {
        ($this->terms)($this->empty);

        expect(translateCliMessages('warning'))->toBe(['TranslationConfig has no language: there is nothing to translate.']);
    });

    it('gives the error when the terms cannot be translated', function () {
        $GLOBALS['pll_stub_languages'] = [];

        ($this->terms)($this->config);

        expect(translateCliMessages('error')[0])->toContain('No multilingual plugin is active');
    });

    it('translates the terms of a taxonomy into a language', function () {
        $GLOBALS['pll_stub_insert_term'] = 50;
        termFixture(50, '[fr] Gardens', '', 0, 'genre');

        ($this->terms)($this->config, ['taxonomy' => 'genre', 'language' => 'fr', 'limit' => '5']);

        expect(translateCliMessages('log'))->toBe(['1 term in the source language.', 'fr: term 5 "Gardens" (genre) created.']);
        expect(translateCliMessages('success'))->toBe(['1 created, 0 updated, 0 up to date, 0 edited by a person, 0 not managed by Føhn, 0 failed.']);
    });

    it('says terms in the plural, and takes a negative limit as no limit', function () {
        $GLOBALS['wp_stub_terms']['genre'] = [$this->term, termFixture(6, 'Parks', '', 0, 'genre')];
        $GLOBALS['pll_stub_term_translations'][6] = ['en' => 6];
        $GLOBALS['pll_stub_insert_term'] = new WP_Error('bad', 'No.');

        ($this->terms)($this->config, ['limit' => '-3']);

        expect(translateCliMessages('log')[0])->toBe('2 terms in the source language.');
        expect(translateCliMessages('success'))->toBe(['0 created, 0 updated, 0 up to date, 0 edited by a person, 0 not managed by Føhn, 2 failed.']);
    });

    it('gives the error for a taxonomy that is not translated or a language that is not configured', function () {
        $GLOBALS['pll_stub_untranslated_taxonomies'] = ['genre'];

        ($this->terms)($this->config, ['taxonomy' => 'genre']);

        expect(translateCliMessages('error')[0])->toContain('The taxonomy "genre" is not translated');
    });

    it('does nothing while another run holds the lock', function () {
        new RunLock()->acquire(time());

        ($this->terms)($this->config);

        expect(translateCliMessages('success'))->toBe([]);
    });
});

describe('StatusCommand for terms', function () {
    it('shows the terms by taxonomy and language, and lists the outdated ones', function () {
        $french = termFixture(50, '[fr] Gardens', '', 0, 'genre');
        $GLOBALS['pll_stub_term_translations'][5] = $GLOBALS['pll_stub_term_translations'][50] = ['en' => 5, 'fr' => 50];
        $GLOBALS['wp_stub_term_meta'][50] = [
            ContentMeta::DIGEST => ContentMeta::digest($french->name, '', ''),
            ContentMeta::SOURCE_DIGEST => 'old',
        ];

        ($this->status)($this->config, ['taxonomy' => 'genre']);

        $table = wp_stub_get_calls('wp_cli_table')[0]['args'];

        expect($table['fields'])->toBe(['taxonomy', 'language', 'untranslated', 'translated', 'outdated', 'edited', 'unmanaged']);
        expect($table['items'])->toBe([['taxonomy' => 'genre', 'language' => 'fr', 'untranslated' => 0, 'translated' => 0, 'outdated' => 1, 'edited' => 0, 'unmanaged' => 0]]);
        expect(translateCliMessages('log'))->toBe(['1 term in the source language.', 'fr outdated genre terms: 5']);
    });

    it('shows the posts and the terms, and only the posts with a post type', function () {
        ($this->status)($this->config);

        expect(wp_stub_get_calls('wp_cli_table'))->toHaveCount(2);

        $GLOBALS['wp_stub_calls'] = [];
        ($this->status)($this->config, ['post-type' => 'page']);

        expect(wp_stub_get_calls('wp_cli_table'))->toHaveCount(1);
        expect(translateCliMessages('log'))->toBe(['1 post in the source language.']);
    });

    it('gives the error for a taxonomy that is not translated', function () {
        $GLOBALS['pll_stub_untranslated_taxonomies'] = ['genre'];

        ($this->status)($this->config, ['taxonomy' => 'genre']);

        expect(translateCliMessages('error')[0])->toContain('The taxonomy "genre" is not translated');
    });
});

/**
 * A source menu with an item to the page 1, whose French translation is the page 100.
 */
function menuCommandFixture(bool $withPost = true): FakePolylangOptions
{
    $GLOBALS['wp_stub_registered_menus'] = ['header' => 'Header', 'footer' => 'Footer'];
    $GLOBALS['wp_stub_menus'] = [1 => menuTerm(1, 'Main menu')];

    if ($withPost) {
        $GLOBALS['pll_stub_post_translations'][1] = $GLOBALS['pll_stub_post_translations'][100] = ['en' => 1, 'fr' => 100];
        menuItem(1, 1, ['type' => 'post_type', 'object' => 'page', 'object_id' => 1, 'post_title' => 'Home']);
    } else {
        menuItem(1, 1, ['post_title' => 'Home']);
    }


    $options = new FakePolylangOptions(['nav_menus' => ['theme' => ['header' => ['en' => 1]]]]);
    $GLOBALS['polylang'] = (object) ['options' => $options];

    return $options;
}

describe('MenusCommand', function () {
    it('warns when the config has no language', function () {
        ($this->menusCommand)($this->empty);

        expect(translateCliMessages('warning'))->toBe(['TranslationConfig has no language: there is nothing to translate.']);
    });

    it('gives the error when the menus cannot be translated', function () {
        $GLOBALS['pll_stub_languages'] = [];

        ($this->menusCommand)($this->config);

        expect(translateCliMessages('error')[0])->toContain('No multilingual plugin is active');
    });

    it('translates the menus of the locations that have a source menu', function () {
        $options = menuCommandFixture();

        ($this->menusCommand)($this->config, ['location' => 'header', 'language' => 'fr', 'limit' => '5']);

        expect(translateCliMessages('log'))->toBe(['1 menu location with a menu in the source language.', 'fr: menu header "Main menu" created as menu 201.']);
        expect(translateCliMessages('success'))->toBe(['1 created, 0 updated, 0 up to date, 0 edited by a person, 0 not managed by Føhn, 0 failed.']);
        expect($options->values['nav_menus']['theme']['header']['fr'])->toBe(201);
        expect($options->saved)->toBe(1);

        // The next run has nothing to do.
        $GLOBALS['wp_stub_calls'] = [];
        ($this->menusCommand)($this->config);

        expect(translateCliMessages('success'))->toBe(['0 created, 0 updated, 1 up to date, 0 edited by a person, 0 not managed by Føhn, 0 failed.']);
    });

    it('says locations in the plural, and takes a negative limit as no limit', function () {
        menuCommandFixture();
        $GLOBALS['wp_stub_menus'][2] = menuTerm(2, 'Footer menu');
        $GLOBALS['polylang']->options->values['nav_menus']['theme']['footer']['en'] = 2;

        ($this->menusCommand)($this->config, ['limit' => '-3']);

        expect(translateCliMessages('log')[0])->toBe('2 menu locations with a menu in the source language.');
        expect(translateCliMessages('success'))->toBe(['2 created, 0 updated, 0 up to date, 0 edited by a person, 0 not managed by Føhn, 0 failed.']);
    });

    it('stops at the limit', function () {
        menuCommandFixture();
        $GLOBALS['wp_stub_menus'][2] = menuTerm(2, 'Footer menu');
        $GLOBALS['polylang']->options->values['nav_menus']['theme']['footer']['en'] = 2;

        ($this->menusCommand)($this->config, ['limit' => '1']);

        expect(translateCliMessages('success'))->toBe(['1 created, 0 updated, 0 up to date, 0 edited by a person, 0 not managed by Føhn, 0 failed.']);
        expect(translateCliMessages('warning')[0])->toContain('The limit of 1 translations is reached');
    });

    it('gives the error for a location that the theme does not have, or a language that is not configured', function () {
        menuCommandFixture();

        ($this->menusCommand)($this->config, ['location' => 'sidebar']);
        ($this->menusCommand)($this->config, ['language' => 'xx']);

        expect(translateCliMessages('error')[0])->toBe('The theme has no menu location "sidebar". Its locations: header, footer.');
        expect(translateCliMessages('error'))->toHaveCount(2);

        $GLOBALS['wp_stub_registered_menus'] = [];
        $GLOBALS['polylang']->options->values['nav_menus'] = [];
        ($this->menusCommand)($this->config, ['location' => 'sidebar']);

        expect(translateCliMessages('error')[2])->toContain('Its locations: none.');
    });

    it('does nothing while another run holds the lock', function () {
        menuCommandFixture();
        new RunLock()->acquire(time());

        ($this->menusCommand)($this->config);

        expect(translateCliMessages('success'))->toBe([]);
    });

    it('counts a failed menu', function () {
        menuCommandFixture();
        $GLOBALS['wp_stub_create_menu'] = new WP_Error('menu_exists', 'The menu exists.');

        ($this->menusCommand)($this->config);

        expect(translateCliMessages('success'))->toBe(['0 created, 0 updated, 0 up to date, 0 edited by a person, 0 not managed by Føhn, 1 failed.']);
        expect(translateCliMessages('warning')[0])->toContain('fr: menu header "Main menu" failed: ');

        unset($GLOBALS['wp_stub_create_menu']);
    });
});

describe('StatusCommand for menus', function () {
    it('shows the menus by location and language', function () {
        menuCommandFixture();

        ($this->status)($this->config);

        $tables = wp_stub_get_calls('wp_cli_table');
        $table = end($tables)['args'];

        expect($table['fields'])->toBe(['location', 'language', 'status']);
        expect($table['items'])->toBe([['location' => 'header', 'language' => 'fr', 'status' => 'untranslated']]);
        expect(translateCliMessages('log'))->toContain('1 menu location with a menu in the source language.');

        ($this->menusCommand)($this->config);
        $GLOBALS['wp_stub_calls'] = [];
        ($this->status)($this->config);
        $tables = wp_stub_get_calls('wp_cli_table');

        expect(end($tables)['args']['items'][0]['status'])->toBe('translated');
    });

    it('does not show the menus with a post type or a taxonomy', function () {
        menuCommandFixture();

        ($this->status)($this->config, ['post-type' => 'page']);
        ($this->status)($this->config, ['taxonomy' => 'genre']);

        expect(implode(' ', translateCliMessages('log')))->not->toContain('menu location');
    });

    it('does not show the menus without Polylang writing', function () {
        menuCommandFixture();
        $GLOBALS['pll_stub_languages'] = [];

        ($this->status)($this->config);

        expect(implode(' ', translateCliMessages('log')))->not->toContain('menu location');
    });
});

describe('RunCommand for menus', function () {
    it('translates the menus after the content', function () {
        menuCommandFixture(false);

        ($this->runCommand)($this->config);

        expect(translateCliMessages('success'))->toBe(['3 created, 0 updated, 0 up to date, 0 edited by a person, 0 not managed by Føhn, 0 failed.']);
        expect(translateCliMessages('log'))->toContain('fr: menu header "Main menu" created as menu 201.');
    });
});

/**
 * One string of Polylang and one translatable setting, as options to translate into French.
 */
function optionsCommandFixture(): void
{
    stringStubsReset();
    Studiometa\Foehn\Settings\Settings::clear();
    stringStub('blogname', 'Gardens');
    $GLOBALS['wp_stub_options']['banner'] = 'Hello';
    Studiometa\Foehn\Settings\Settings::declare([
        'banner' => Studiometa\Foehn\Settings\Setting::string(translatable: true),
    ]);
}

describe('OptionsCommand', function () {
    beforeEach(function () {
        $this->optionsCommand = fn(
            TranslationConfig $config,
            array $args = [],
        ) => new Studiometa\Foehn\Translate\Console\OptionsCommand(new WpCli(), $config, translateRun($config))(
            [],
            $args,
        );
        optionsCommandFixture();
    });

    afterEach(function () {
        stringStubsReset();
        Studiometa\Foehn\Settings\Settings::clear();
    });

    it('warns when the config has no language', function () {
        ($this->optionsCommand)($this->empty);

        expect(translateCliMessages('warning'))->toBe([
            'TranslationConfig has no language: there is nothing to translate.',
        ]);
    });

    it('gives the error when the options cannot be translated', function () {
        $GLOBALS['pll_stub_languages'] = [];

        ($this->optionsCommand)($this->config);

        expect(translateCliMessages('error'))->toBe([
            'No multilingual plugin is active. Translating content needs Polylang.',
        ]);
    });

    it('translates the strings and the settings, and writes the report', function () {
        ($this->optionsCommand)($this->config, ['language' => 'fr', 'limit' => '5']);

        expect($GLOBALS['pll_stub_mo']['fr'])->toBe(['Gardens' => '[fr] Gardens']);
        expect($GLOBALS['wp_stub_options']['banner_fr'])->toBe('[fr] Hello');
        expect(translateCliMessages('log'))->toBe([
            '2 options in the source language.',
            'fr: option string:blogname created.',
            'fr: option setting:banner created.',
        ]);
        expect(translateCliMessages('success'))->toBe([
            '2 created, 0 updated, 0 up to date, 0 edited by a person, 0 not managed by Føhn, 0 failed.',
        ]);
    });

    it('says option in the singular, and takes a negative limit as no limit', function () {
        stringStubsReset();

        ($this->optionsCommand)($this->config, ['limit' => '-1']);

        expect(translateCliMessages('log')[0])->toBe('1 option in the source language.');
    });

    it('gives the error for a language that is not configured', function () {
        ($this->optionsCommand)($this->config, ['language' => 'xx']);

        expect(translateCliMessages('error'))->not->toBe([]);
        expect($GLOBALS['wp_stub_options'])->not->toHaveKey('banner_xx');
    });

    it('does nothing while another run holds the lock', function () {
        new RunLock()->acquire(time());

        ($this->optionsCommand)($this->config);

        expect(translateCliMessages('success'))->toBe([]);
        expect($GLOBALS['wp_stub_options'])->not->toHaveKey('banner_fr');
    });

    it('counts the strings that Føhn did not write', function () {
        $GLOBALS['pll_stub_mo']['fr'] = ['Gardens' => 'Jardins'];

        ($this->optionsCommand)($this->config);

        expect(translateCliMessages('success'))->toBe([
            '1 created, 0 updated, 0 up to date, 0 edited by a person, 1 not managed by Føhn, 0 failed.',
        ]);
    });
});

describe('StatusCommand for options', function () {
    beforeEach(function () {
        optionsCommandFixture();
    });

    afterEach(function () {
        stringStubsReset();
        Studiometa\Foehn\Settings\Settings::clear();
    });

    it('counts the strings and the settings by kind and language', function () {
        $GLOBALS['wp_stub_options']['banner_fr'] = 'Bonjour';

        ($this->status)($this->config);

        $tables = wp_stub_get_calls('wp_cli_table');
        $table = end($tables)['args'];

        expect($table['fields'])->toBe(['kind', 'language', 'untranslated', 'translated', 'outdated', 'edited', 'unmanaged']);
        expect($table['items'])->toBe([
            [
                'kind' => 'string',
                'language' => 'fr',
                'untranslated' => 1,
                'translated' => 0,
                'outdated' => 0,
                'edited' => 0,
                'unmanaged' => 0,
            ],
            [
                'kind' => 'setting',
                'language' => 'fr',
                'untranslated' => 0,
                'translated' => 0,
                'outdated' => 0,
                'edited' => 0,
                'unmanaged' => 1,
            ],
        ]);
        expect(translateCliMessages('log'))->toContain('2 options in the source language.');
    });

    it('does not show the options with a post type or a taxonomy', function () {
        ($this->status)($this->config, ['post-type' => 'page']);
        ($this->status)($this->config, ['taxonomy' => 'genre']);

        expect(implode(' ', translateCliMessages('log')))->not->toContain('options in the source');
    });
});

describe('RunCommand for options', function () {
    afterEach(function () {
        stringStubsReset();
        Studiometa\Foehn\Settings\Settings::clear();
    });

    it('translates the options after the terms and before the content', function () {
        optionsCommandFixture();

        ($this->runCommand)($this->config);

        $created = array_values(array_filter(translateCliMessages('log'), static fn(string $line): bool => str_contains(
            $line,
            'created',
        )));

        expect($created)->toBe([
            'fr: term 5 "Gardens" (genre) created.',
            'fr: option string:blogname created.',
            'fr: option setting:banner created.',
            'fr: post 1 "Title 1" (page) created.',
        ]);
    });
});
