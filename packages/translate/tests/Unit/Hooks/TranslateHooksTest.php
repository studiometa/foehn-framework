<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsAction;
use Studiometa\Foehn\Attributes\AsFilter;
use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Console\ContentCommand;
use Studiometa\Foehn\Translate\Console\MenusCommand;
use Studiometa\Foehn\Translate\Console\OptionsCommand;
use Studiometa\Foehn\Translate\Console\RunCommand;
use Studiometa\Foehn\Translate\Console\StatusCommand;
use Studiometa\Foehn\Translate\Console\TermsCommand;
use Studiometa\Foehn\Translate\Content\AcfFields;
use Studiometa\Foehn\Translate\Content\ContentMeta;
use Studiometa\Foehn\Translate\Hooks\HooksCheck;
use Studiometa\Foehn\Translate\Hooks\TranslateHooks;
use Studiometa\Foehn\Translate\Review\ReviewAdmin;
use Studiometa\Foehn\Translate\Review\ReviewItems;
use Studiometa\Foehn\Translate\Review\Reviews;

/**
 * Every class of the package that has hook attributes.
 *
 * @return list<class-string>
 */
function translateClassesWithHooks(): array
{
    $classes = [];

    foreach (glob(__DIR__ . '/../../../src/*/*.php') ?: [] as $file) {
        $class = 'Studiometa\\Foehn\\Translate\\' . basename(dirname($file)) . '\\' . basename($file, '.php');

        if (!class_exists($class)) {
            continue;
        }

        foreach ((new ReflectionClass($class))->getMethods() as $method) {
            if ($method->getAttributes(AsAction::class) !== [] || $method->getAttributes(AsFilter::class) !== []) {
                $classes[$class] = $class;
            }
        }
    }

    return array_values($classes);
}

beforeEach(function () {
    wp_stub_reset();
    $GLOBALS['wp_stub_post_meta'] = [];
    $config = new TranslationConfig(languages: ['fr' => ['locale' => 'fr_FR', 'driver' => 'fake']]);
    $this->hooks = new TranslateHooks(new ContentMeta(), new AcfFields(), new ReviewAdmin(new Reviews($config)));
});

describe('TranslateHooks', function () {
    it('is the only class of the package with hook attributes', function () {
        expect(translateClassesWithHooks())->toBe([TranslateHooks::class]);
    });

    it('registers each hook once, on the hook that it names', function () {
        $registered = [];

        foreach ((new ReflectionClass(TranslateHooks::class))->getMethods() as $method) {
            foreach ([AsAction::class, AsFilter::class] as $attribute) {
                foreach ($method->getAttributes($attribute) as $reflection) {
                    $registered[] = $reflection->newInstance()->hook;
                }
            }
        }

        sort($registered);

        expect($registered)->toBe([
            'add_meta_boxes',
            'admin_init',
            'admin_notices',
            'admin_post_foehn_translate_review',
            'category_row_actions',
            'page_row_actions',
            'pll_copy_post_metas',
            'pll_copy_post_metas',
            'pll_copy_term_metas',
            'post_row_actions',
            'pre_get_posts',
            'restrict_manage_posts',
            'saved_term',
            'tag_row_actions',
            'wp_after_insert_post',
        ]);
    });

    it('keeps the meta of Føhn out of the meta that Polylang copies', function () {
        expect($this->hooks->excludeMetaFromPolylang(['a', ContentMeta::DIGEST, ContentMeta::REVIEW]))->toBe(['a']);
        expect($this->hooks->excludeMetaFromPolylangTerms(['a', ContentMeta::DIGEST]))->toBe(['a']);
        expect($this->hooks->excludeAcfFromSync(['a'], false, 0))->toBe(['a']);
    });

    it('calls the review tools', function () {
        $post = new WP_Post();
        $post->ID = 100;
        $post->post_type = 'revision';
        $query = new WP_Query();

        $this->hooks->registerReview();
        $this->hooks->reviewFilter($query);
        $this->hooks->reviewMetaBox('page', null);
        $this->hooks->reviewPostSaved(100, $post);
        $this->hooks->reviewTermSaved(200, 200, 'genre');
        $this->hooks->reviewNotice();

        ob_start();
        $this->hooks->reviewDropdown('page', 'bottom');

        expect(ob_get_clean())->toBe('');
        expect($this->hooks->reviewPostRowActions(['edit' => 'Edit'], $post))->toBe(['edit' => 'Edit']);
        expect($this->hooks->reviewTermRowActions([], new WP_Term()))->toBe([]);
        expect(method_exists($this->hooks, 'handleReview'))->toBeTrue();
    });
});

describe('HooksCheck', function () {
    it('tells whether TranslateHooks is in FoehnConfig::$hooks', function () {
        expect((new HooksCheck(new FoehnConfig()))->registered())->toBeFalse();
        expect((new HooksCheck(new FoehnConfig(hooks: [TranslateHooks::class])))->registered())->toBeTrue();
    });

    it('warns with what breaks and how to fix it', function () {
        (new HooksCheck(new FoehnConfig()))->warn(new WpCli());

        $messages = translateCliMessages('warning');

        expect($messages)->toHaveCount(1);
        expect($messages[0])->toContain(
            'Polylang copies the meta of Føhn',
            'review tools of the admin do not run',
            'Studiometa\\Foehn\\Translate\\Hooks\\TranslateHooks::class',
            'wp foehn discovery:clear',
        );
    });

    it('stays silent when the hooks are registered', function () {
        (new HooksCheck(new FoehnConfig(hooks: [TranslateHooks::class])))->warn(new WpCli());

        expect(translateCliMessages('warning'))->toBe([]);
    });

    it('warns from each command that translates', function () {
        $config = new TranslationConfig();
        $run = translateRun($config);
        $check = new HooksCheck(new FoehnConfig());
        $commands = [
            new RunCommand(new WpCli(), $config, $run, $check),
            new ContentCommand(new WpCli(), $config, $run, $check),
            new TermsCommand(new WpCli(), $config, $run, $check),
            new MenusCommand(new WpCli(), $config, $run, $check),
            new OptionsCommand(new WpCli(), $config, $run, $check),
            new StatusCommand(new WpCli(), $config, $run, new ReviewItems($config, new Reviews($config)), $check),
        ];

        foreach ($commands as $command) {
            wp_stub_reset();
            $command([], []);

            expect(translateCliMessages('warning'))->toContain(HooksCheck::MESSAGE);
        }
    });
});
