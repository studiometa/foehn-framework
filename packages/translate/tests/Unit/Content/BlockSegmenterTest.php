<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Content\BlockSegmenter;
use Studiometa\Foehn\Translate\Format;

/**
 * A parsed block, as `parse_blocks()` gives it.
 *
 * @param array<string, mixed> $attrs
 * @param list<array<string, mixed>> $inner
 * @param list<string|null> $content
 */
function segmentBlock(?string $name, array $attrs = [], array $inner = [], array $content = []): array
{
    return [
        'blockName' => $name,
        'attrs' => $attrs,
        'innerBlocks' => $inner,
        'innerHTML' => implode('', array_filter($content, is_string(...))),
        'innerContent' => $content,
    ];
}

/**
 * The segments of blocks, in order.
 *
 * @return list<array{string, string}>
 */
function segmentsOf(BlockSegmenter $segmenter, array $blocks): array
{
    $segments = [];

    $segmenter->map($blocks, static function (string $text, Format $format) use (&$segments): string {
        $segments[] = [$format->value, $text];

        return $text;
    });

    return $segments;
}

it('translates the HTML of a freeform block, and skips a freeform block with no text', function () {
    $blocks = [
        segmentBlock(null, [], [], ["<p>Classic paragraph</p>\n"]),
        segmentBlock(null, [], [], ["\n\n"]),
        segmentBlock('core/group', [], [], ['<div></div>']),
    ];

    expect(segmentsOf($this->segmenter, $blocks))->toBe([['html', "<p>Classic paragraph</p>\n"]]);

    $result = $this->segmenter->map($blocks, static fn(string $text): string => strtoupper($text));

    expect($result[0]['innerHTML'])->toBe("<P>CLASSIC PARAGRAPH</P>\n");
    expect($result[1]['innerHTML'])->toBe("\n\n");
});

it('decodes the entities before the visitor sees a text', function () {
    $blocks = [
        segmentBlock('core/paragraph', [], [], ['<p>The visitor&#8217;s &amp; the&nbsp;guest</p>']),
        segmentBlock('app/hero', ['title' => 'It&#8217;s', 'body' => '<b>Don&#8217;t</b>']),
    ];

    expect(segmentsOf($this->segmenter, $blocks))->toBe([
        ['html', "<p>The visitor’s &amp; the\u{00A0}guest</p>"],
        ['text', 'It’s'],
        ['html', '<b>Don’t</b>'],
    ]);
});

it('decodes the entities of the text nodes only, and keeps the attributes of a tag', function () {
    $blocks = [segmentBlock('core/paragraph', [], [], ["<p><a title='visitor&#39;s guide' href=\"/a?x=1&amp;y=2\">The visitor&#8217;s page</a></p>"])];

    expect(segmentsOf($this->segmenter, $blocks))->toBe([
        ['html', "<p><a title='visitor&#39;s guide' href=\"/a?x=1&amp;y=2\">The visitor’s page</a></p>"],
    ]);
});

beforeEach(function () {
    $this->segmenter = new BlockSegmenter(static fn(string $name): array => match ($name) {
        'app/hero' => ['title' => 'text', 'body' => 'html'],
        default => [],
    });
});

describe('BlockSegmenter', function () {
    it('translates the translatable attributes of a Føhn block, with their format', function () {
        $blocks = [segmentBlock('app/hero', ['title' => 'Hello', 'body' => '<em>Hi</em>', 'url' => '/a', 'level' => 2])];

        expect(segmentsOf($this->segmenter, $blocks))->toBe([['text', 'Hello'], ['html', '<em>Hi</em>']]);

        $mapped = $this->segmenter->map($blocks, static fn(string $text): string => strtoupper($text));

        expect($mapped[0]['attrs'])->toBe(['title' => 'HELLO', 'body' => '<EM>HI</EM>', 'url' => '/a', 'level' => 2]);
    });

    it('skips an empty or a non-string attribute', function () {
        $blocks = [segmentBlock('app/hero', ['title' => '  ', 'body' => ['a']])];

        expect(segmentsOf($this->segmenter, $blocks))->toBe([]);
    });

    it('translates a chunk of a core block of the allow-list as HTML', function () {
        $blocks = [segmentBlock('core/paragraph', [], [], ['<p>Hello <strong>you</strong></p>'])];

        expect(segmentsOf($this->segmenter, $blocks))->toBe([['html', '<p>Hello <strong>you</strong></p>']]);

        $mapped = $this->segmenter->map($blocks, static fn(string $text): string => '[fr] ' . $text);

        expect($mapped[0]['innerContent'])->toBe(['[fr] <p>Hello <strong>you</strong></p>']);
        expect($mapped[0]['innerHTML'])->toBe('[fr] <p>Hello <strong>you</strong></p>');
    });

    it('leaves the chunks without text, the null slots and the inner blocks in place', function () {
        $item = segmentBlock('core/list-item', [], [], ['<li>One</li>']);
        $list = segmentBlock('core/list', [], [$item], ["<ul class=\"wp-block-list\">\n", null, "\n</ul>"]);

        expect(segmentsOf($this->segmenter, [$list]))->toBe([['html', '<li>One</li>']]);

        $mapped = $this->segmenter->map([$list], static fn(string $text): string => 'X');

        expect($mapped[0]['innerContent'])->toBe(["<ul class=\"wp-block-list\">\n", null, "\n</ul>"]);
        expect($mapped[0]['innerBlocks'][0]['innerContent'])->toBe(['X']);
    });

    it('translates the alt of an image as text, and its caption as HTML', function () {
        $html = '<figure class="wp-block-image"><img src="a.jpg" alt="A red door"/><figcaption class="wp-element-caption">Front</figcaption></figure>';
        $blocks = [segmentBlock('core/image', ['id' => 4], [], [$html])];

        $segments = segmentsOf($this->segmenter, $blocks);

        expect($segments)->toHaveCount(2);
        expect($segments[0][0])->toBe('html');
        expect($segments[0][1])->not->toContain('A red door')->toContain('Front', 'src="a.jpg"');
        expect($segments[1])->toBe(['text', 'A red door']);

        $mapped = $this->segmenter->map($blocks, static fn(string $text, Format $format): string => $format === Format::Text ? 'Une porte rouge' : $text);

        expect($mapped[0]['innerContent'][0])->toContain('alt="Une porte rouge"', 'src="a.jpg"');
    });

    it('visits an alt once, from its source, and keeps it out of the HTML segment', function () {
        $html = '<p>Hello</p><figure><img src="a.jpg" alt="A red door"/></figure>';
        $blocks = [segmentBlock('core/image', [], [], [$html])];
        $calls = [];

        $mapped = $this->segmenter->map($blocks, static function (string $text, Format $format) use (&$calls): string {
            $calls[] = [$format->value, $text];

            return '[fr] ' . $text;
        });

        expect(array_filter($calls, static fn(array $call): bool => str_contains($call[1], 'A red door')))->toHaveCount(1);
        expect($calls[1])->toBe(['text', 'A red door']);
        expect($mapped[0]['innerContent'][0])->toContain('alt="[fr] A red door"')->not->toContain('[fr] [fr]');
    });

    it('keeps the escaping of an alt that does not change, and escapes one that does', function () {
        $html = '<figure class="wp-block-image"><img src="a.jpg" alt="Ada&#039;s &amp; co"/></figure>';
        $blocks = [segmentBlock('core/image', [], [], [$html])];

        expect($this->segmenter->map($blocks, static fn(string $text): string => $text)[0]['innerContent'][0])->toBe($html);

        $mapped = $this->segmenter->map($blocks, static fn(string $text): string => 'Le "chat" & moi');

        expect($mapped[0]['innerContent'][0])->toContain('alt="Le &quot;chat&quot; &amp; moi"');
    });

    it('does not translate a core block that is not in the allow-list, and walks its inner blocks', function () {
        $paragraph = segmentBlock('core/paragraph', [], [], ['<p>Inside</p>']);
        $group = segmentBlock('core/group', [], [$paragraph], ['<div class="wp-block-group">', null, '</div>']);
        $html = segmentBlock('core/html', [], [], ['<p>Raw</p>']);

        expect(segmentsOf($this->segmenter, [$html, $group]))->toBe([['html', '<p>Inside</p>']]);
    });

    it('gives a translation the form of the void tags of its source', function () {
        $blocks = [segmentBlock('core/paragraph', [], [], ['<p>One<br/>two</p>'])];

        $mapped = $this->segmenter->map($blocks, static fn(string $text): string => '<p>Un<br>deux</p>');

        expect($mapped[0]['innerContent'][0])->toBe('<p>Un<br/>deux</p>');
    });

    it('lists the allow-listed core blocks', function () {
        expect(BlockSegmenter::CORE_BLOCKS)->toBe([
            'core/paragraph',
            'core/heading',
            'core/list',
            'core/list-item',
            'core/quote',
            'core/button',
            'core/image',
        ]);
    });
});
