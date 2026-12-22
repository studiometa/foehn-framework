<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Content\BlockSegmenter;
use Studiometa\Foehn\Translate\Content\PostContent;
use Studiometa\Foehn\Translate\Content\SegmentTranslator;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Tests\Support\RecordingTranslator;

beforeEach(function () {
    $this->directory = translateTempDirectory();
    $this->segments = new SegmentTranslator(
        new TranslationMemory($this->directory),
        new RecordingTranslator(),
        new TargetLanguage('fr', 'fr_FR', 'en-fr', 'fake'),
        Budget::unlimited(),
    );
    // The content of these tests is JSON: one paragraph block for each HTML string.
    $this->content = new PostContent(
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
    );
});

afterEach(function () {
    translateRemoveDirectory($this->directory);
});

describe('PostContent', function () {
    it('parses and serializes the blocks with the functions of WordPress by default', function () {
        $content = new PostContent(new BlockSegmenter(static fn(): array => []));

        $result = $content->translate('Title', '<p>Body</p>', '', $this->segments);

        expect($result['title'])->toBe('[fr] Title');
        expect($result['content'])->toContain('<p>Body</p>');
        expect($result['excerpt'])->toBe('');
    });

    it('translates the title, the excerpt and the blocks', function () {
        $result = $this->content->translate('Title', '["<p>One<\/p>","<p>Two<\/p>"]', 'Short', $this->segments);

        expect($result)->toBe([
            'title' => '[fr] Title',
            'content' => '["[fr] <p>One<\/p>","[fr] <p>Two<\/p>"]',
            'excerpt' => '[fr] Short',
        ]);
    });

    it('gives the engine the characters of the entities, and keeps the output valid', function () {
        $engine = new RecordingTranslator();
        $segments = new SegmentTranslator(
            new TranslationMemory($this->directory),
            $engine,
            new TargetLanguage('fr', 'fr_FR', 'en-fr', 'fake'),
            Budget::unlimited(),
        );

        $result = $this->content->translate(
            'The visitor&#8217;s guide',
            '["<p>The visitor&#8217;s guide &amp; the&nbsp;map<\/p>"]',
            '',
            $segments,
        );

        expect(array_merge(...array_column($engine->calls, 0)))->toContain('The visitor’s guide', "<p>The visitor’s guide &amp; the\u{00A0}map</p>");
        expect($result['title'])->toBe('[fr] The visitor’s guide');
        expect(json_decode($result['content'], true))->toBe(["[fr] <p>The visitor’s guide &amp; the\u{00A0}map</p>"]);
    });

    it('keeps an empty excerpt, and a content with no text, as they are', function () {
        $result = $this->content->translate('', '[]', '', $this->segments);

        expect($result)->toBe(['title' => '', 'content' => '[]', 'excerpt' => '']);
    });
});
