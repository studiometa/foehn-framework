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

    it('does not change a text without an entity', function () {
        expect(Entities::decode('Hello')) ->toBe('Hello');
    });
});
