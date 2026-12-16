<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Content\BlockSegmenter;
use Studiometa\Foehn\Translate\Content\PostContent;
use Studiometa\Foehn\Translate\Content\SegmentTranslator;
use Studiometa\Foehn\Translate\Drivers\FakeTranslator;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
use Studiometa\Foehn\Translate\Run\Budget;

/**
 * The real block parser of WordPress, when its files are there (WP_CORE_DIR, or the starter of the monorepo).
 * The parser is the one of core. The serializer is its `serialize_block()`, without the filters.
 */
function roundTripParser(): ?WP_Block_Parser
{
    $core = getenv('WP_CORE_DIR') ?: dirname(__DIR__, 4) . '/starter/web/wp';

    if (!class_exists('WP_Block_Parser') && is_file($core . '/wp-includes/class-wp-block-parser.php')) {
        foreach ([
            'html-api/class-wp-html-span',
            'html-api/class-wp-html-text-replacement',
            'html-api/class-wp-html-token',
            'html-api/class-wp-html-attribute-token',
            'html-api/class-wp-html-doctype-info',
            'html-api/class-wp-html-tag-processor',
            'class-wp-block-processor',
            'class-wp-block-parser-block',
            'class-wp-block-parser-frame',
            'class-wp-block-parser',
        ] as $file) {
            if (is_file($core . '/wp-includes/' . $file . '.php')) {
                require_once $core . '/wp-includes/' . $file . '.php';
            }
        }
    }

    return class_exists('WP_Block_Parser') && class_exists('WP_Block_Processor') ? new WP_Block_Parser() : null;
}

/**
 * @param array<string, mixed> $block
 */
function roundTripSerialize(array $block): string
{
    $inner = 0;
    $html = '';

    foreach ($block['innerContent'] as $chunk) {
        $html .= is_string($chunk) ? $chunk : roundTripSerialize($block['innerBlocks'][$inner++]);
    }

    if ($block['blockName'] === null) {
        return $html;
    }

    $name = str_starts_with($block['blockName'], 'core/') ? substr($block['blockName'], 5) : $block['blockName'];
    $attrs = $block['attrs'] === [] ? '' : json_encode($block['attrs'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ' ';

    return $html === ''
        ? '<!-- wp:' . $name . ' ' . $attrs . '/-->'
        : '<!-- wp:' . $name . ' ' . $attrs . '-->' . $html . '<!-- /wp:' . $name . ' -->';
}

/**
 * The block structure without the text: names, attributes and inner blocks.
 *
 * @param array<int, array<string, mixed>> $blocks
 */
function roundTripShape(array $blocks): array
{
    $shape = [];

    foreach ($blocks as $block) {
        if ($block['blockName'] === null && trim($block['innerHTML']) === '') {
            continue;
        }

        $shape[] = [$block['blockName'], $block['attrs'], roundTripShape($block['innerBlocks'])];
    }

    return $shape;
}

beforeEach(function () {
    $this->parser = roundTripParser();
    $this->directory = null;
    $this->parser !== null || $this->markTestSkipped('The WordPress core files are not installed: set WP_CORE_DIR to its directory.');
    $this->directory = translateTempDirectory();
});

afterEach(function () {
    $this->directory === null || translateRemoveDirectory($this->directory);
});

describe('Round trip of the core blocks', function () {
    it('parses to the same blocks after the translation, and serializes stably', function (string $content) {
        $parse = fn(string $text): array => $this->parser->parse($text);
        $serialize = static fn(array $blocks): string => implode('', array_map(roundTripSerialize(...), $blocks));
        // The source is the form that the serializer writes.
        $source = $serialize($parse($content));

        $translated = new PostContent(new BlockSegmenter(static fn(): array => []), $parse, $serialize)->translate(
            'Title',
            $source,
            '',
            new SegmentTranslator(
                new TranslationMemory($this->directory),
                new FakeTranslator(),
                new TargetLanguage('fr', 'fr_FR', 'en-fr', 'fake'),
                Budget::unlimited(),
            ),
        )['content'];

        expect($translated)->not->toBe($source);
        expect(roundTripShape($parse($translated)))->toBe(roundTripShape($parse($source)));
        expect($serialize($parse($translated)))->toBe($translated);
    })->with([
        'paragraph' => ['<!-- wp:paragraph --><p>First <strong>bold</strong> line<br>second<br/>line</p><!-- /wp:paragraph -->'],
        'heading' => ['<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Welcome home</h3><!-- /wp:heading -->'],
        'list' => ['<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>One</li><!-- /wp:list-item --><!-- wp:list-item --><li>Two <em>items</em></li><!-- /wp:list-item --></ul><!-- /wp:list -->'],
        'quote' => ['<!-- wp:quote --><blockquote class="wp-block-quote"><!-- wp:paragraph --><p>Quoted words</p><!-- /wp:paragraph --><cite>Someone</cite></blockquote><!-- /wp:quote -->'],
        'button' => ['<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button {"url":"/a"} --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/a">Click here</a></div><!-- /wp:button --></div><!-- /wp:buttons -->'],
        'image' => ['<!-- wp:image {"sizeSlug":"large"} --><figure class="wp-block-image size-large"><img src="https://example.com/a.jpg" alt="A red door"/><figcaption class="wp-element-caption">Front door</figcaption></figure><!-- /wp:image -->'],
        'image without a caption' => ['<!-- wp:image --><figure class="wp-block-image"><img src="https://example.com/a.jpg" alt="A red door"/></figure><!-- /wp:image -->'],
    ]);

    it('copies a block that is not in the allow-list as it is', function () {
        $content = '<!-- wp:html --><p>Raw markup</p><!-- /wp:html -->';
        $segmenter = new BlockSegmenter(static fn(): array => []);
        $blocks = $this->parser->parse($content);

        expect($segmenter->map($blocks, static fn(string $text): string => 'X'))->toBe($blocks);
    });
});
