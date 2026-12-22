<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Content\BlockSegmenter;
use Studiometa\Foehn\Translate\Content\ContentMeta;
use Studiometa\Foehn\Translate\Content\ContentTranslator;
use Studiometa\Foehn\Translate\Content\Harvest;
use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Translate\Content\Outcome;
use Studiometa\Foehn\Translate\Content\PostContent;
use Studiometa\Foehn\Translate\Content\SegmentTranslator;
use Studiometa\Foehn\Translate\Content\Status;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Exceptions\UnavailableException;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Tests\Support\FakeMultilingual;
use Studiometa\Foehn\Translate\Tests\Support\RecordingTranslator;

function contentPost(int $id, string $title = 'Title', string $content = 'Body', string $excerpt = ''): WP_Post
{
    $post = new WP_Post();
    $post->ID = $id;
    $post->post_title = $title;
    $post->post_content = $content;
    $post->post_excerpt = $excerpt;
    $post->post_author = 7;
    $post->post_type = 'page';
    $GLOBALS['wp_stub_posts'][$id] = $post;

    return $post;
}

/**
 * The French translation of post 1, as it is stored.
 */
function frenchPost(FakeMultilingual $multilingual, int $id = 2): WP_Post
{
    $multilingual->languageOf[1] = 'en';
    $multilingual->languageOf[$id] = 'fr';
    $multilingual->groups[1] = $multilingual->groups[$id] = ['en' => 1, 'fr' => $id];

    return contentPost($id, '[fr] Title', '[fr] Body');
}

beforeEach(function () {
    wp_stub_reset();
    $GLOBALS['wp_stub_posts'] = [];
    $GLOBALS['wp_stub_post_meta'] = [];
    unset($GLOBALS['wp_stub_insert_post']);

    $this->directory = translateTempDirectory();
    $this->multilingual = new FakeMultilingual();
    $this->multilingual->languageOf[1] = 'en';
    $this->language = new TargetLanguage('fr', 'fr_FR', 'en-fr', 'fake');
    $this->segments = fn(?Closure $answer = null): SegmentTranslator => new SegmentTranslator(
        new TranslationMemory($this->directory),
        new RecordingTranslator($answer),
        $this->language,
        Budget::unlimited(),
    );
    $this->translator = fn(?FakeMultilingual $writer = null, string $status = 'draft'): ContentTranslator => new ContentTranslator(
        new TranslationConfig(source: 'en', languages: ['fr' => ['locale' => 'fr_FR']], postStatus: $status),
        $this->multilingual,
        $writer,
        // A content with no block: the title and the excerpt are the segments.
        new PostContent(new BlockSegmenter(static fn(): array => []), static fn(): array => [], static fn(): string => ''),
    );
    $this->source = contentPost(1, 'Title', 'Body', 'Short');
});

afterEach(function () {
    translateRemoveDirectory($this->directory);
});

describe('ContentTranslator', function () {
    it('creates a draft translation, links it and stores the digests', function () {
        $GLOBALS['wp_stub_insert_post'] = 2;
        contentPost(2, '[fr] Title', 'Body', '[fr] Short');

        $outcome = ($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());

        expect($outcome)->toBe(Outcome::Created);

        $postarr = wp_stub_get_calls('wp_insert_post')[0]['args']['postarr'];

        expect($postarr)->toMatchArray([
            'post_title' => '[fr] Title',
            'post_excerpt' => '[fr] Short',
            'post_type' => 'page',
            'post_status' => 'draft',
            'post_author' => 7,
            'post_parent' => 0,
        ]);
        expect($this->multilingual->languageOf[2])->toBe('fr');
        expect($this->multilingual->groups[1])->toBe(['en' => 1, 'fr' => 2]);

        $meta = $GLOBALS['wp_stub_post_meta'][2];

        expect($meta[ContentMeta::AI_TRANSLATED])->toBe('1');
        expect($meta[ContentMeta::SOURCE_DIGEST])->toBe(ContentMeta::digest('Title', 'Body', 'Short'));
        expect($meta[ContentMeta::DIGEST])->toBe(ContentMeta::digest('[fr] Title', 'Body', '[fr] Short'));
        expect($meta[ContentMeta::REVIEW])->toBe('machine');
    });

    it('gives a new translation a slug from its translated title, a draft too', function () {
        $GLOBALS['wp_stub_insert_post'] = 2;
        contentPost(2);

        ($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());

        $call = wp_stub_get_calls('wp_unique_post_slug')[0]['args'];

        expect(wp_stub_get_calls('wp_insert_post')[0]['args']['postarr']['post_name'])->toBe('fr-title');
        // The slug is checked as the slug of a published post, because WordPress does not check a draft.
        expect([$call['slug'], $call['post_status'], $call['post_type']])->toBe(['fr-title', 'publish', 'page']);
    });

    it('ends the slug with the code of the language when the slug is taken, and WordPress does the rest', function () {
        $GLOBALS['wp_stub_insert_post'] = 2;
        $GLOBALS['wp_stub_taken_slugs'] = ['fr-title'];
        contentPost(2);

        ($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());

        expect(wp_stub_get_calls('wp_insert_post')[0]['args']['postarr']['post_name'])->toBe('fr-title-fr');
    });

    it('leaves the number to WordPress when the slug with the language is taken too', function () {
        $GLOBALS['wp_stub_insert_post'] = 2;
        $GLOBALS['wp_stub_taken_slugs'] = ['fr-title', 'fr-title-fr'];
        contentPost(2);

        ($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());

        expect(wp_stub_get_calls('wp_insert_post')[0]['args']['postarr']['post_name'])->toBe('fr-title-fr-2');
    });

    it('gives no slug to a translation whose title makes none', function () {
        $GLOBALS['wp_stub_insert_post'] = 2;
        contentPost(2);

        ($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)(static fn(): string => '!!!'));

        expect(wp_stub_get_calls('wp_insert_post')[0]['args']['postarr']['post_name'])->toBe('');
    });

    it('gives a slug to an existing translation that has none, and keeps the slug of one that has one', function () {
        $translator = ($this->translator)($this->multilingual);
        $french = frenchPost($this->multilingual);
        $GLOBALS['wp_stub_post_meta'][2] = [
            ContentMeta::DIGEST => ContentMeta::digest($french->post_title, 'Body', ''),
            ContentMeta::SOURCE_DIGEST => ContentMeta::digest('Title', 'Old', 'Short'),
        ];
        $french->post_content = 'Body';

        $translator->translate($this->source, $this->language, ($this->segments)());

        expect(wp_stub_get_calls('wp_update_post')[0]['args']['postarr']['post_name'])->toBe('fr-title');

        $french->post_name = 'edited-slug';
        $GLOBALS['wp_stub_post_meta'][2][ContentMeta::SOURCE_DIGEST] = ContentMeta::digest('Title', 'Old', 'Short');
        $GLOBALS['wp_stub_post_meta'][2][ContentMeta::DIGEST] = ContentMeta::digest($french->post_title, $french->post_content, $french->post_excerpt);
        $GLOBALS['wp_stub_calls'] = [];
        $translator->translate($this->source, $this->language, ($this->segments)());

        expect(wp_stub_get_calls('wp_update_post')[0]['args']['postarr'])->not->toHaveKey('post_name');
    });

    it('loses the review when the source changes and the post is translated again', function () {
        $french = frenchPost($this->multilingual);
        $GLOBALS['wp_stub_post_meta'][2] = [
            ContentMeta::AI_TRANSLATED => '1',
            ContentMeta::DIGEST => ContentMeta::digest($french->post_title, $french->post_content, $french->post_excerpt),
            ContentMeta::SOURCE_DIGEST => 'old',
            ContentMeta::REVIEWED => ContentMeta::digest($french->post_title, $french->post_content, $french->post_excerpt),
            ContentMeta::REVIEW => 'outdated',
        ];

        expect(($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)()))->toBe(Outcome::Updated);
        expect($GLOBALS['wp_stub_post_meta'][2])->not->toHaveKey(ContentMeta::REVIEWED);
        expect($GLOBALS['wp_stub_post_meta'][2][ContentMeta::REVIEW])->toBe('machine');
    });

    it('uses the status of the config for a new translation', function () {
        $GLOBALS['wp_stub_insert_post'] = 2;
        contentPost(2);

        ($this->translator)($this->multilingual, 'pending')->translate($this->source, $this->language, ($this->segments)());

        expect(wp_stub_get_calls('wp_insert_post')[0]['args']['postarr']['post_status'])->toBe('pending');
    });

    it('gives a published source the publish status of the config', function () {
        $GLOBALS['wp_stub_insert_post'] = 2;
        contentPost(2);

        ($this->translator)($this->multilingual, 'publish')->translate($this->source, $this->language, ($this->segments)());

        expect(wp_stub_get_calls('wp_insert_post')[0]['args']['postarr']['post_status'])->toBe('publish');
    });

    it('never makes a translation more public than its source', function (string $status) {
        $GLOBALS['wp_stub_insert_post'] = 2;
        contentPost(2);
        $this->source->post_status = $status;

        ($this->translator)($this->multilingual, 'publish')->translate($this->source, $this->language, ($this->segments)());

        expect(wp_stub_get_calls('wp_insert_post')[0]['args']['postarr']['post_status'])->toBe($status);
    })->with(['draft', 'pending', 'private', 'future']);

    it('gives the translation the password and the date of its source', function () {
        $GLOBALS['wp_stub_insert_post'] = 2;
        contentPost(2);
        $this->source->post_password = 'secret';
        $this->source->post_date = '2020-01-02 03:04:05';

        ($this->translator)($this->multilingual, 'publish')->translate($this->source, $this->language, ($this->segments)());

        expect(wp_stub_get_calls('wp_insert_post')[0]['args']['postarr'])->toMatchArray([
            'post_password' => 'secret',
            'post_date' => '2020-01-02 03:04:05',
        ]);
    });

    it('keeps the title of the source when a filter says that it is not translated', function () {
        $GLOBALS['wp_stub_insert_post'] = 2;
        contentPost(2);
        add_filter('foehn/translate/title', static fn(bool $translate, WP_Post $post): bool => $post->post_type !== 'page', 10, 2);

        ($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());

        expect(wp_stub_get_calls('wp_insert_post')[0]['args']['postarr'])->toMatchArray([
            'post_title' => 'Title',
            'post_excerpt' => '[fr] Short',
        ]);
    });

    it('puts a new translation under the translation of the parent', function () {
        $parent = contentPost(10);
        $this->multilingual->groups[10] = ['en' => 10, 'fr' => 11];
        $this->source->post_parent = 10;
        $GLOBALS['wp_stub_insert_post'] = 2;
        contentPost(2);

        ($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());

        expect(wp_stub_get_calls('wp_insert_post')[0]['args']['postarr']['post_parent'])->toBe(11);
    });

    it('is untranslated, then translated, then outdated when the source changes', function () {
        $translator = ($this->translator)($this->multilingual);
        $GLOBALS['wp_stub_insert_post'] = 2;
        contentPost(2, '[fr] Title', 'Body', '[fr] Short');

        expect($translator->status($this->source, 'fr'))->toBe(Status::Untranslated);

        $translator->translate($this->source, $this->language, ($this->segments)());

        expect($translator->status($this->source, 'fr'))->toBe(Status::Translated);
        expect($translator->translate($this->source, $this->language, ($this->segments)()))->toBe(Outcome::UpToDate);

        $this->source->post_content = 'New body';

        expect($translator->status($this->source, 'fr'))->toBe(Status::Outdated);
    });

    it('updates an outdated translation that nobody edited, with no new language or link', function () {
        $translator = ($this->translator)($this->multilingual);
        $french = frenchPost($this->multilingual);
        $french->post_content = 'Body';
        $GLOBALS['wp_stub_post_meta'][2] = [
            ContentMeta::DIGEST => ContentMeta::digest($french->post_title, 'Body', ''),
            ContentMeta::SOURCE_DIGEST => ContentMeta::digest('Title', 'Old', 'Short'),
        ];

        expect($translator->status($this->source, 'fr'))->toBe(Status::Outdated);
        expect($translator->translate($this->source, $this->language, ($this->segments)()))->toBe(Outcome::Updated);
        expect(wp_stub_get_calls('wp_update_post')[0]['args']['postarr']['ID'])->toBe(2);
        expect(wp_stub_get_calls('wp_insert_post'))->toBe([]);
        expect($GLOBALS['wp_stub_post_meta'][2][ContentMeta::SOURCE_DIGEST])->toBe(ContentMeta::digest('Title', 'Body', 'Short'));
    });

    it('never overwrites a translation that a person changed', function () {
        $translator = ($this->translator)($this->multilingual);
        $french = frenchPost($this->multilingual);
        $GLOBALS['wp_stub_post_meta'][2] = [
            ContentMeta::DIGEST => ContentMeta::digest('[fr] Title', 'What the machine wrote', ''),
            ContentMeta::SOURCE_DIGEST => ContentMeta::digest('Title', 'Old', 'Short'),
        ];

        expect($translator->status($this->source, 'fr'))->toBe(Status::Edited);
        expect($translator->translate($this->source, $this->language, ($this->segments)()))->toBe(Outcome::Edited);
        expect(wp_stub_get_calls('wp_update_post'))->toBe([]);
        expect($french->post_content)->toBe('[fr] Body');
    });

    it('never translates again, even with --retranslate, a translation that Føhn did not write', function () {
        $french = frenchPost($this->multilingual);
        $translator = ($this->translator)($this->multilingual);

        expect($translator->status($this->source, 'fr'))->toBe(Status::Unmanaged);
        expect($translator->translate($this->source, $this->language, ($this->segments)(), true))->toBe(Outcome::Unmanaged);
        expect(wp_stub_get_calls('wp_update_post'))->toBe([]);
        expect($french->post_content)->toBe('[fr] Body');
    });

    it('never overwrites a translation that a person wrote, even a draft', function () {
        frenchPost($this->multilingual)->post_status = 'draft';

        $translator = ($this->translator)($this->multilingual);

        expect($translator->status($this->source, 'fr'))->toBe(Status::Unmanaged);
        expect($translator->translate($this->source, $this->language, ($this->segments)()))->toBe(Outcome::Unmanaged);
    });

    it('gives a translation the terms that it lacks, and says it completed it', function () {
        $translator = ($this->translator)($this->multilingual);
        $french = frenchPost($this->multilingual);
        $GLOBALS['wp_stub_post_meta'][2] = [
            ContentMeta::DIGEST => ContentMeta::digest($french->post_title, $french->post_content, ''),
            ContentMeta::SOURCE_DIGEST => ContentMeta::digest('Title', 'Body', 'Short'),
        ];
        $this->multilingual->assignsTerms = true;

        expect($translator->translate($this->source, $this->language, ($this->segments)()))->toBe(Outcome::Completed);
        expect($this->multilingual->missingTerms)->toBe([[1, 2, 'fr']]);
        expect(wp_stub_get_calls('wp_update_post'))->toBe([]);

        $this->multilingual->assignsTerms = false;

        expect($translator->translate($this->source, $this->language, ($this->segments)()))->toBe(Outcome::UpToDate);
    });

    it('gives the terms that it lacks to a translation that a person edited, and leaves its text', function () {
        frenchPost($this->multilingual);
        $this->multilingual->assignsTerms = true;

        expect(($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)()))->toBe(Outcome::Completed);
        expect(wp_stub_get_calls('wp_update_post'))->toBe([]);
    });

    it('needs a writer', function () {
        $translator = ($this->translator)(null);

        expect(fn() => $translator->translate($this->source, $this->language, ($this->segments)()))
            ->toThrow(UnavailableException::class, 'needs Polylang');
    });

    it('fails with the message of WordPress when it cannot save', function () {
        $GLOBALS['wp_stub_insert_post'] = new WP_Error('db', 'Database is gone');
        $translator = ($this->translator)($this->multilingual);

        expect(fn() => $translator->translate($this->source, $this->language, ($this->segments)()))
            ->toThrow(TranslatorException::class, 'Database is gone');
    });

    it('takes the meta keys out of the meta that Polylang copies', function () {
        $filtered = new ContentMeta()->excludeFromPolylang(['_thumbnail_id', ContentMeta::DIGEST, 'x', ContentMeta::AI_TRANSLATED, ContentMeta::SOURCE_DIGEST, ContentMeta::FIELDS]);

        expect($filtered)->toBe(['_thumbnail_id', 'x']);
    });

    it('asks the writer to copy the source into a new translation, with the comment and ping status', function () {
        $GLOBALS['wp_stub_insert_post'] = 2;
        contentPost(2);
        $this->source->comment_status = 'closed';
        $this->source->ping_status = 'closed';

        ($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());

        $postarr = wp_stub_get_calls('wp_insert_post')[0]['args']['postarr'];

        expect($this->multilingual->copies)->toBe([[1, 2, 'fr']]);
        expect($postarr['comment_status'])->toBe('closed');
        expect($postarr['ping_status'])->toBe('closed');
    });

    it('copies the source again when it updates a translation', function () {
        $translator = ($this->translator)($this->multilingual);
        frenchPost($this->multilingual);
        $GLOBALS['wp_stub_post_meta'][2] = [
            ContentMeta::DIGEST => ContentMeta::digest('[fr] Title', '[fr] Body', ''),
            ContentMeta::SOURCE_DIGEST => ContentMeta::digest('Title', 'Old', 'Short'),
        ];

        $translator->translate($this->source, $this->language, ($this->segments)());

        expect($this->multilingual->copies)->toBe([[1, 2, 'fr']]);
    });

    describe('translated fields', function () {
        beforeEach(function () {
            add_filter('pll_post_metas_to_export', static fn(array $keys): array => [...$keys, 'location' => 1]);
            $GLOBALS['wp_stub_insert_post'] = 2;
            $GLOBALS['wp_stub_post_meta'][1] = ['location' => 'Osaka', '_location' => 'field_loc'];
            contentPost(2, '[fr] Title', 'Body', '[fr] Short');
        });

        it('writes the translated fields after the copy, with their ACF reference', function () {
            ($this->translator)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());

            $meta = $GLOBALS['wp_stub_post_meta'][2];

            expect($meta['location'])->toBe('[fr] Osaka');
            expect($meta['_location'])->toBe('field_loc');
            expect($meta[ContentMeta::FIELDS])->toBe('["location"]');
            expect($meta[ContentMeta::DIGEST])->toBe(
                ContentMeta::digest('[fr] Title', 'Body', '[fr] Short', ['location' => '[fr] Osaka']),
            );
            expect($meta[ContentMeta::SOURCE_DIGEST])->toBe(
                ContentMeta::digest('Title', 'Body', 'Short', ['location' => 'Osaka']),
            );
        });

        it('is edited when a person changes a translated field', function () {
            $translator = ($this->translator)($this->multilingual);
            $translator->translate($this->source, $this->language, ($this->segments)());

            expect($translator->status($this->source, 'fr'))->toBe(Status::Translated);

            $GLOBALS['wp_stub_post_meta'][2]['location'] = 'Ōsaka, Japon';

            expect($translator->status($this->source, 'fr'))->toBe(Status::Edited);
        });

        it('is outdated when a translated field of the source changes', function () {
            $translator = ($this->translator)($this->multilingual);
            $translator->translate($this->source, $this->language, ($this->segments)());
            $GLOBALS['wp_stub_post_meta'][1]['location'] = 'Kyoto';

            expect($translator->status($this->source, 'fr'))->toBe(Status::Outdated);
        });

        it('translates the fields again when it updates a translation', function () {
            $translator = ($this->translator)($this->multilingual);
            $translator->translate($this->source, $this->language, ($this->segments)());
            $GLOBALS['wp_stub_post_meta'][1]['location'] = 'Kyoto';

            expect($translator->translate($this->source, $this->language, ($this->segments)()))->toBe(Outcome::Updated);
            expect($GLOBALS['wp_stub_post_meta'][2]['location'])->toBe('[fr] Kyoto');
        });

        it('keeps a field in the digest when the source has no value for it any more', function () {
            $translator = ($this->translator)($this->multilingual);
            $translator->translate($this->source, $this->language, ($this->segments)());
            $GLOBALS['wp_stub_post_meta'][1]['location'] = '';

            $translator->translate($this->source, $this->language, ($this->segments)());

            expect($GLOBALS['wp_stub_post_meta'][2][ContentMeta::FIELDS])->toBe('["location"]');
            expect($translator->status($this->source, 'fr'))->toBe(Status::Translated);
        });

        it('is edited when a person fills in a field that the engine left empty or unchanged', function () {
            add_filter('pll_post_metas_to_export', static fn(array $keys): array => [...$keys, 'phone' => 1]);
            $GLOBALS['wp_stub_post_meta'][1]['location'] = '';
            $GLOBALS['wp_stub_post_meta'][1]['phone'] = '+81 6 1234 5678';
            $translator = ($this->translator)($this->multilingual);
            $translator->translate($this->source, $this->language, ($this->segments)());

            expect($GLOBALS['wp_stub_post_meta'][2][ContentMeta::FIELDS])->toBe('["location","phone"]');
            expect($translator->status($this->source, 'fr'))->toBe(Status::Translated);

            $GLOBALS['wp_stub_post_meta'][2]['location'] = 'Osaka';

            expect($translator->status($this->source, 'fr'))->toBe(Status::Edited);
        });

        it('does not see as edited a translation that has the digest of the previous version', function () {
            $translator = ($this->translator)($this->multilingual);
            frenchPost($this->multilingual);
            $GLOBALS['wp_stub_post_meta'][2] = [
                'location' => 'Osaka (copied)',
                ContentMeta::DIGEST => ContentMeta::digest('[fr] Title', '[fr] Body', ''),
                ContentMeta::SOURCE_DIGEST => ContentMeta::digest('Title', 'Body', 'Short'),
            ];

            // The digest has no field: the translation is as the previous version wrote it, and the source has a field now.
            expect($translator->status($this->source, 'fr'))->toBe(Status::Outdated);
        });
    });
});

describe('ContentTranslator learning', function () {
    beforeEach(function () {
        // The content of these tests is JSON: one paragraph block for each HTML string.
        $this->json = static fn(string ...$paragraphs): string => (string) json_encode($paragraphs);
        $this->learner = fn(?FakeMultilingual $writer = null): ContentTranslator => new ContentTranslator(
            new TranslationConfig(source: 'en', languages: ['fr' => ['locale' => 'fr_FR']]),
            $this->multilingual,
            $writer,
            new PostContent(
                new BlockSegmenter(static fn(): array => []),
                static fn(string $content): array => array_map(
                    static fn(string $html): array => [
                        'blockName' => 'core/paragraph',
                        'attrs' => [],
                        'innerBlocks' => [],
                        'innerHTML' => $html,
                        'innerContent' => [$html],
                    ],
                    json_decode($content, true),
                ),
                static fn(array $blocks): string => (string) json_encode(array_column($blocks, 'innerHTML')),
            ),
        );
        $this->memory = new TranslationMemory($this->directory);
        // A new instance reads the file: the segments of the tests have their own.
        $this->entry = fn(Format $format, string $source): ?array => new TranslationMemory($this->directory)->getEntries('en', 'fr', $format, [$source])[$source] ?? null;
        $this->source = contentPost(1, 'Title', ($this->json)('<p>Hello</p>', '<p>Bye</p>'), 'Short');
        // What the machine wrote.
        $this->memory->putMany('en', 'fr', Format::Html, ['<p>Hello</p>' => '[fr] <p>Hello</p>', '<p>Bye</p>' => '[fr] <p>Bye</p>'], 'fake', '1');
        $this->memory->putMany('en', 'fr', Format::Text, ['Title' => '[fr] Title', 'Short' => '[fr] Short'], 'fake', '1');
        // The translation, as Føhn wrote it, then edited by a person: the first paragraph.
        $this->edited = function (array $paragraphs = ['<p>Salut</p>', '[fr] <p>Bye</p>'], bool $machine = true, bool $keys = true): WP_Post {
            $french = frenchPost($this->multilingual);
            $french->post_title = '[fr] Title';
            $french->post_content = ($this->json)(...$paragraphs);
            $french->post_excerpt = '[fr] Short';
            $GLOBALS['wp_stub_post_meta'][2] = [
                ContentMeta::DIGEST => 'what the machine wrote',
                ContentMeta::SOURCE_DIGEST => ContentMeta::digest($this->source->post_title, $this->source->post_content, $this->source->post_excerpt),
            ] + ($machine ? [ContentMeta::AI_TRANSLATED => '1'] : []);

            if ($keys) {
                // The keys of the segments of the source that Føhn translated.
                $GLOBALS['wp_stub_post_meta'][2][ContentMeta::SEGMENTS] = (string) json_encode([
                    'title' => [TranslationMemory::key(Format::Text, 'Title')],
                    'content' => [TranslationMemory::key(Format::Html, '<p>Hello</p>'), TranslationMemory::key(Format::Html, '<p>Bye</p>')],
                    'excerpt' => [TranslationMemory::key(Format::Text, 'Short')],
                ]);
            }

            return $french;
        };
    });

    it('learns what a person wrote in a translation of Føhn, when a run finds it edited', function () {
        ($this->edited)();
        $segments = ($this->segments)();

        $outcome = ($this->learner)($this->multilingual)->translate($this->source, $this->language, $segments);

        expect($outcome)->toBe(Outcome::Edited);
        expect($segments->harvest->learned)->toBe(1);
        expect($segments->harvest->unaligned)->toBe([]);
        expect(($this->entry)(Format::Html, '<p>Hello</p>'))->toBe(['<p>Salut</p>', 'human']);
        expect(($this->entry)(Format::Html, '<p>Bye</p>'))->toBe(['[fr] <p>Bye</p>', 'fake']);
        expect(wp_stub_get_calls('wp_update_post'))->toBe([]);
    });

    it('learns nothing from a translation that Føhn did not write, also with --retranslate', function () {
        ($this->edited)();
        // Føhn never wrote it: it has no digest. The marker of a machine translation is there, as when a copy brought it.
        $keys = $GLOBALS['wp_stub_post_meta'][2][ContentMeta::SEGMENTS];
        $GLOBALS['wp_stub_post_meta'][2] = [ContentMeta::AI_TRANSLATED => '1', ContentMeta::SEGMENTS => $keys];
        $segments = ($this->segments)();

        $outcome = ($this->learner)($this->multilingual)->translate($this->source, $this->language, $segments, true);

        expect($outcome)->toBe(Outcome::Unmanaged);
        expect($segments->harvest->learned)->toBe(0);
        expect(($this->entry)(Format::Html, '<p>Hello</p>'))->toBe(['[fr] <p>Hello</p>', 'fake']);
    });

    it('stores the keys of the segments that it translates', function () {
        $GLOBALS['wp_stub_insert_post'] = 2;
        contentPost(2, '[fr] Title', '', '[fr] Short');
        $this->source->post_content = ($this->json)('<p>Hello</p>');
        $this->source->post_excerpt = '';

        ($this->learner)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());

        expect(json_decode($GLOBALS['wp_stub_post_meta'][2][ContentMeta::SEGMENTS], true))->toBe([
            'title' => [TranslationMemory::key(Format::Text, 'Title')],
            'content' => [TranslationMemory::key(Format::Html, '<p>Hello</p>')],
            'excerpt' => [],
        ]);
    });

    it('pairs a translation that has no stored keys by position, while the source is the same', function () {
        ($this->edited)(keys: false);
        $segments = ($this->segments)();

        ($this->learner)($this->multilingual)->translate($this->source, $this->language, $segments);

        expect($segments->harvest->learned)->toBe(1);
        expect(($this->entry)(Format::Html, '<p>Hello</p>'))->toBe(['<p>Salut</p>', 'human']);
    });

    it('learns nothing from a translation that has no stored keys when the source changed since', function () {
        ($this->edited)(keys: false);
        $this->source->post_content = ($this->json)('<p>Hello</p>', '<p>Changed</p>');
        $segments = ($this->segments)();

        ($this->learner)($this->multilingual)->translate($this->source, $this->language, $segments);

        expect($segments->harvest->learned)->toBe(0);
        expect($segments->harvest->unaligned)->toBe(['post 2']);
    });

    it('pairs the segments by their keys, when the source changed or moved since', function () {
        ($this->edited)();
        $this->source->post_content = ($this->json)('<p>Bye</p>', '<p>Changed</p>', '<p>Hello</p>');
        $segments = ($this->segments)();

        ($this->learner)($this->multilingual)->translate($this->source, $this->language, $segments);

        // The translation has two segments, as Føhn wrote it: the source has three now, but Hello is still there.
        expect($segments->harvest->learned)->toBe(1);
        expect(($this->entry)(Format::Html, '<p>Hello</p>'))->toBe(['<p>Salut</p>', 'human']);
        expect(($this->entry)(Format::Html, '<p>Changed</p>'))->toBeNull();
    });

    it('learns the same edit once', function () {
        ($this->edited)();

        ($this->learner)($this->multilingual)->translate($this->source, $this->language, ($this->segments)());
        $segments = ($this->segments)();
        ($this->learner)($this->multilingual)->translate($this->source, $this->language, $segments);

        expect($segments->harvest->learned)->toBe(0);
    });

    it('learns nothing from a field whose structure is not the one of the source', function () {
        ($this->edited)(['<p>Salut</p>', '[fr] <p>Bye</p>', '<p>Added</p>']);
        $segments = ($this->segments)();

        ($this->learner)($this->multilingual)->translate($this->source, $this->language, $segments);

        expect($segments->harvest->learned)->toBe(0);
        expect($segments->harvest->unaligned)->toBe(['post 2 content']);
        expect(($this->entry)(Format::Html, '<p>Hello</p>'))->toBe(['[fr] <p>Hello</p>', 'fake']);

        // The translation has the segments that Føhn wrote, with another format.
        ($this->edited)();
        $segments = ($this->segments)();
        $GLOBALS['wp_stub_posts'][1]->post_content = ($this->json)('Hello', '<p>Bye</p>');
        $this->memory->put('en', 'fr', Format::Text, 'Hello', '[fr] Hello', 'fake', '1');

        expect($segments->harvest->learn('x', [[Format::Text, 'Hello']], [[Format::Html, 'Hallo']], false, [TranslationMemory::key(Format::Text, 'Hello')]))->toBe(0);
        expect($segments->harvest->unaligned)->toBe(['x']);
    });

    it('learns the title and the excerpt, apart from the content', function () {
        $french = ($this->edited)();
        $french->post_title = 'Titel';
        $french->post_excerpt = '';
        $segments = ($this->segments)();

        ($this->learner)($this->multilingual)->translate($this->source, $this->language, $segments);

        expect(($this->entry)(Format::Text, 'Title'))->toBe(['Titel', 'human']);
        expect($segments->harvest->unaligned)->toBe(['post 2 excerpt']);
    });

    it('does not learn from a translation that a person wrote: Føhn did not write it', function () {
        ($this->edited)(machine: false);
        $segments = ($this->segments)();

        expect(($this->learner)($this->multilingual)->translate($this->source, $this->language, $segments))->toBe(Outcome::Edited);
        expect($segments->harvest->learned)->toBe(0);
    });

    it('translates an edited post again, and keeps the text of the person for the segments that did not change', function () {
        ($this->edited)();
        $this->source->post_content = ($this->json)('<p>Hello</p>', '<p>Changed</p>');
        $engine = new RecordingTranslator();
        $segments = new SegmentTranslator($this->memory, $engine, $this->language, Budget::unlimited());

        $outcome = ($this->learner)($this->multilingual)->translate($this->source, $this->language, $segments, true);

        expect($outcome)->toBe(Outcome::Updated);
        // Only the segment that changed goes to the engine.
        expect($engine->calls)->toBe([[['<p>Changed</p>'], Format::Html]]);
        $postarr = wp_stub_get_calls('wp_update_post')[0]['args']['postarr'];
        expect($postarr['post_content'])->toBe(wp_slash(($this->json)('<p>Salut</p>', '[fr] <p>Changed</p>')));
        expect($GLOBALS['wp_stub_post_meta'][2][ContentMeta::REVIEW])->toBe('machine');
        expect($GLOBALS['wp_stub_post_meta'][2][ContentMeta::SOURCE_DIGEST])->toBe(ContentMeta::digest('Title', $this->source->post_content, 'Short'));
    });

    it('translates again a translation that a person wrote, and learns it first, when it is asked', function () {
        ($this->edited)(machine: false);
        $segments = ($this->segments)();

        $outcome = ($this->learner)($this->multilingual)->translate($this->source, $this->language, $segments, true);

        expect($outcome)->toBe(Outcome::Updated);
        expect($segments->harvest->learned)->toBe(1);
        expect(wp_stub_get_calls('wp_update_post')[0]['args']['postarr']['post_content'])->toBe(wp_slash(($this->json)('<p>Salut</p>', '[fr] <p>Bye</p>')));
    });

    it('has nothing to translate again in a translation that is up to date', function () {
        $french = frenchPost($this->multilingual);
        $GLOBALS['wp_stub_post_meta'][2] = [
            ContentMeta::DIGEST => ContentMeta::digest($french->post_title, $french->post_content, ''),
            ContentMeta::SOURCE_DIGEST => ContentMeta::digest('Title', $this->source->post_content, 'Short'),
        ];

        $outcome = ($this->learner)($this->multilingual)->translate($this->source, $this->language, ($this->segments)(), true);

        expect($outcome)->toBe(Outcome::UpToDate);
        expect(wp_stub_get_calls('wp_update_post'))->toBe([]);
    });

    it('learns the text that a person approves, as human entries', function () {
        $french = ($this->edited)(['[fr] <p>Hello</p>', '[fr] <p>Bye</p>']);
        $translator = ($this->learner)($this->multilingual);
        $GLOBALS['wp_stub_post_meta'][2][ContentMeta::DIGEST] = ContentMeta::digest($french->post_title, $french->post_content, $french->post_excerpt);
        $harvest = new Harvest($this->memory, 'en', 'fr');

        expect($translator->approve($french, $this->source, $harvest))->toBeTrue();
        expect($harvest->learned)->toBe(4);
        expect(($this->entry)(Format::Html, '<p>Hello</p>'))->toBe(['[fr] <p>Hello</p>', 'human']);
        expect(($this->entry)(Format::Text, 'Title'))->toBe(['[fr] Title', 'human']);

        // A new machine translation never replaces them.
        $this->memory->put('en', 'fr', Format::Html, '<p>Hello</p>', 'Machine', 'fake', '2');

        expect(($this->entry)(Format::Html, '<p>Hello</p>')[1])->toBe('human');
    });

    it('learns the change of a person when it checks a translation that is edited and outdated', function () {
        $french = ($this->edited)();
        $this->source->post_content = ($this->json)('<p>Hello</p>', '<p>Bye</p>', '<p>New</p>');
        $GLOBALS['wp_stub_post_meta'][2][ContentMeta::SOURCE_DIGEST] = 'old';
        $harvest = new Harvest($this->memory, 'en', 'fr');

        expect(($this->learner)($this->multilingual)->approve($french, $this->source, $harvest))->toBeTrue();
        // The translation has the two segments that Føhn wrote: the new paragraph of the source is not in it.
        expect($harvest->unaligned)->toBe([]);
        expect(($this->entry)(Format::Html, '<p>Hello</p>'))->toBe(['<p>Salut</p>', 'human']);
    });

    it('approves with no harvest', function () {
        $french = ($this->edited)(['[fr] <p>Hello</p>', '[fr] <p>Bye</p>']);
        $GLOBALS['wp_stub_post_meta'][2][ContentMeta::DIGEST] = ContentMeta::digest($french->post_title, $french->post_content, $french->post_excerpt);

        expect(($this->learner)($this->multilingual)->approve($french, $this->source))->toBeTrue();
        expect(($this->entry)(Format::Html, '<p>Hello</p>')[1])->toBe('fake');
    });

    it('learns the translated fields that a person changed', function () {
        add_filter('pll_post_metas_to_export', static fn(array $keys): array => [...$keys, 'location' => 1]);
        $GLOBALS['wp_stub_post_meta'][1] = ['location' => 'Osaka'];
        $this->memory->put('en', 'fr', Format::Text, 'Osaka', '[fr] Osaka', 'fake', '1');
        $french = ($this->edited)(['[fr] <p>Hello</p>', '[fr] <p>Bye</p>']);
        $GLOBALS['wp_stub_post_meta'][2]['location'] = 'Ōsaka';
        $GLOBALS['wp_stub_post_meta'][2][ContentMeta::FIELDS] = '["location"]';
        $segments = ($this->segments)();

        ($this->learner)($this->multilingual)->translate($this->source, $this->language, $segments);

        expect(($this->entry)(Format::Text, 'Osaka'))->toBe(['Ōsaka', 'human']);
        expect($segments->harvest->unaligned)->toBe([]);
    });
});
