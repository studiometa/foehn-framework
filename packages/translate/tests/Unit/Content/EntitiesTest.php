<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Content\Entities;

describe('Entities', function () {
    it('decodes the numeric and the named entities', function () {
        expect(Entities::decode('visitor&#8217;s &#x2019; &eacute;t&eacute; &hellip;'))->toBe('visitor’s ’ été …');
        expect(Entities::decode('a&nbsp;b'))->toBe("a\u{00A0}b");
    });

    it('keeps the four entities that HTML needs, and the unknown ones', function () {
        $text = '&amp; &lt;b&gt; &quot; &#38; &#x3C; &#62; &#34; &unknown; AT&T';

        expect(Entities::decode($text))->toBe($text);
    });

    it('decodes the text nodes of HTML and keeps the tags and their attributes', function () {
        expect(Entities::decodeHtml("<a title='a&#39;b'>c&#8217;d</a>"))->toBe("<a title='a&#39;b'>c’d</a>");
        expect(Entities::decodeHtml('no entity'))->toBe('no entity');
        expect(Entities::decodeHtml('a &#8217; <b'))->toBe('a ’ <b');
    });

    it('does not change a text without an entity', function () {
        expect(Entities::decode('Hello')) ->toBe('Hello');
    });
});
