<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Typography\FrenchRule;
use Studiometa\Foehn\Translate\Typography\Rule;
use Studiometa\Foehn\Translate\Typography\Typography;

describe('FrenchRule', function () {
    it('puts a narrow no-break space before ; ! and ?, and a no-break space before :', function () {
        $rule = new FrenchRule();

        expect($rule->apply('Bonjour ! Comment ça va ? Oui ; non : peut-être.'))->toBe(
            "Bonjour\u{202F}! Comment ça va\u{202F}? Oui\u{202F}; non\u{00A0}: peut-être.",
        );
        expect($rule->apply('Quoi?'))->toBe("Quoi\u{202F}?");
        expect($rule->apply('Heure :'))->toBe("Heure\u{00A0}:");
    });

    it('turns the apostrophe after a letter or a digit into the typographic apostrophe', function () {
        $rule = new FrenchRule();

        expect($rule->apply("L'image d'aujourd'hui, c'est l'an 2000'"))->toBe("L’image d’aujourd’hui, c’est l’an 2000’");
        expect($rule->apply("Un mot 'entre guillemets' ici"))->toBe("Un mot 'entre guillemets’ ici");
    });

    it('keeps the apostrophe of URLs, entities, placeholders and when it is not after a letter', function () {
        $rule = new FrenchRule();

        expect($rule->apply("Voir https://example.com/l'a ici"))->toBe("Voir https://example.com/l'a ici");
        expect($rule->apply("Tom &#039;s {name}'"))->toBe("Tom &#039;s {name}'");
        expect($rule->apply("'début"))->toBe("'début");
    });

    it('puts no-break spaces inside the guillemets', function () {
        $rule = new FrenchRule();

        expect($rule->apply('Il dit «bonjour» puis « salut ».'))->toBe("Il dit «\u{00A0}bonjour\u{00A0}» puis «\u{00A0}salut\u{00A0}».");
    });

    it('keeps the content of code elements as it is', function () {
        $rule = new FrenchRule();
        $html = "Mon l'ami ! <code>l'amour ? a : b</code> et <PRE class=\"x\">l'eau !\n« x »</PRE><kbd>l'a</kbd><samp>l'a</samp> l'été <script>var a = 'l'b;</script><style>a:b{}</style>";

        expect($rule->apply($html))->toBe(
            "Mon l\u{2019}ami\u{202F}! <code>l'amour ? a : b</code> et <PRE class=\"x\">l'eau !\n« x »</PRE><kbd>l'a</kbd><samp>l'a</samp> l\u{2019}été <script>var a = 'l'b;</script><style>a:b{}</style>",
        );
    });

    it('is idempotent', function () {
        $rule = new FrenchRule();
        $once = $rule->apply('Quoi ? « Oui » : non ; bien !');

        expect($rule->apply($once))->toBe($once);
    });

    it('keeps URLs, times, entities, placeholders and clusters of marks', function (string $text) {
        expect((new FrenchRule())->apply($text))->toBe($text);
    })->with([
        'url' => 'Voir https://example.com/a?b=1;c ici',
        'time' => 'Ouvert à 10:30',
        'entity' => 'Tom &amp;',
        'printf' => 'Valeur %s;%1$s;%d',
        'curly' => 'Bonjour {name};{{ count }}',
        'email' => 'mailto:a@example.com',
        'scope' => 'a::b',
        'ellipsis' => 'Vraiment…?',
    ]);

    it('puts a space between a placeholder and the mark after it', function () {
        expect((new FrenchRule())->apply('Supprimer %s ?'))->toBe("Supprimer %s\u{202F}?");
    });

    it('does not double a mark that follows another one', function () {
        expect((new FrenchRule())->apply('Quoi ?!'))->toBe("Quoi\u{202F}?!");
    });
});

describe('Typography', function () {
    it('applies the rule of a language code or a locale, whatever its case', function (string $language) {
        expect(Typography::for($language)->apply('Oui !'))->toBe("Oui\u{202F}!");
    })->with(['fr', 'fr_FR', 'fr-CA', 'FR_be']);

    it('keeps the text of a language that has no rule', function () {
        expect(Typography::for('de_DE')->apply('Ja !'))->toBe('Ja !');
        expect(Typography::for('')->apply('Ja !'))->toBe('Ja !');
    });

    it('never changes a tag, an attribute or a comment', function () {
        $html = '<p class="a ?" title="Oui !" data-x="a : b">Oui !</p><!-- Oui ! --><img alt="Non ?" src="x.png">';

        expect(Typography::for('fr')->apply($html))->toBe(
            '<p class="a ?" title="Oui !" data-x="a : b">Oui' . "\u{202F}" . '!</p><!-- Oui ! --><img alt="Non ?" src="x.png">',
        );
    });

    it('skips the content of script, style, code and pre', function () {
        $html = '<script>a ? b : c</script><p>Oui !</p><CODE>x ? y</CODE><pre class="x">a ! b</pre><code/>Non ?<style>a:b</style>';

        expect(Typography::for('fr')->apply($html))->toBe(
            '<script>a ? b : c</script><p>Oui' . "\u{202F}" . '!</p><CODE>x ? y</CODE><pre class="x">a ! b</pre><code/>Non' . "\u{202F}" . '?<style>a:b</style>',
        );
    });

    it('closes a raw tag that has white space before its end', function () {
        $html = "<code>a ? b</code ><p>Oui !</p><PRE>a ! b</pre\n><p>Non ?</p>";

        expect(Typography::for('fr')->apply($html))->toBe(
            "<code>a ? b</code ><p>Oui\u{202F}!</p><PRE>a ! b</pre\n><p>Non\u{202F}?</p>",
        );
    });

    it('skips the content of kbd and samp', function () {
        expect(Typography::for('fr')->apply("<kbd>l'a ?</kbd> l'a ?<samp>l'a !</samp>"))->toBe(
            "<kbd>l'a ?</kbd> l\u{2019}a\u{202F}?<samp>l'a !</samp>",
        );
    });

    it('spaces a mark that starts the text after a tag', function () {
        expect(Typography::for('fr')->apply('<a href="x">Où</a> ? <b>Note</b>: oui'))->toBe(
            "<a href=\"x\">Où</a>\u{202F}? <b>Note</b>\u{00A0}: oui",
        );
    });

    it('keeps a tag whose quoted attribute holds a greater-than sign', function () {
        $html = '<a href="/search?q=a>b" title=\'x > y ?\'>Oui !</a>';

        expect(Typography::for('fr')->apply($html))->toBe(
            "<a href=\"/search?q=a>b\" title='x > y ?'>Oui\u{202F}!</a>",
        );
    });

    it('accepts a rule of its own', function () {
        $rule = new class implements Rule {
            public function apply(string $text): string
            {
                return strtoupper($text);
            }
        };

        expect((new Typography($rule))->apply('<b>a</b>'))->toBe('<b>A</b>');
    });
});
