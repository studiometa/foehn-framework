<?php

declare(strict_types=1);

use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Console\ContentCommand;
use Studiometa\Foehn\Translate\Console\RunCommand;
use Studiometa\Foehn\Translate\Console\StatusCommand;
use Studiometa\Foehn\Translate\Content\ContentMeta;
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
    $this->status = fn(TranslationConfig $config, array $args = []) => new StatusCommand(new WpCli(), $config, translateRun($config))([], $args);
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
        expect(translateCliMessages('log'))->toBe(['1 post in the source language.', 'fr: post 1 created.']);
        expect(translateCliMessages('success'))->toBe(['1 created, 0 updated, 0 up to date, 0 edited by a person, 0 failed.']);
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

        expect($table['fields'])->toBe(['language', 'untranslated', 'translated', 'outdated', 'edited']);
        expect($table['items'])->toBe([['language' => 'fr', 'untranslated' => 0, 'translated' => 0, 'outdated' => 1, 'edited' => 0]]);
        expect(translateCliMessages('log'))->toBe(['1 post in the source language.', 'fr outdated: 1']);
    });

    it('does not list outdated posts when there is none, and says posts in the plural', function () {
        $GLOBALS['wp_stub_get_posts'] = [$this->source, commandPost(3)];

        ($this->status)($this->config);

        expect(translateCliMessages('log'))->toBe(['2 posts in the source language.']);
    });
});

describe('RunCommand', function () {
    it('translates the strings and the content with the time limit of the command', function () {
        ($this->runCommand)($this->config, ['time-limit' => '60']);

        expect(translateCliMessages('success'))->toBe(['1 created, 0 updated, 0 up to date, 0 edited by a person, 0 failed.']);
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
