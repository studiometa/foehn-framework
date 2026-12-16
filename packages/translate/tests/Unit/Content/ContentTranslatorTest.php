<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Content\BlockSegmenter;
use Studiometa\Foehn\Translate\Content\ContentMeta;
use Studiometa\Foehn\Translate\Content\ContentTranslator;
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

    it('never overwrites a translation that a person wrote, even a draft', function () {
        frenchPost($this->multilingual)->post_status = 'draft';

        $translator = ($this->translator)($this->multilingual);

        expect($translator->status($this->source, 'fr'))->toBe(Status::Edited);
        expect($translator->translate($this->source, $this->language, ($this->segments)()))->toBe(Outcome::Edited);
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
