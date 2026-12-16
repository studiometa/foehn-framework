<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Content\HtmlForm;

describe('HtmlForm', function () {
    it('gives the void tags the form of the source', function (string $source, string $translated, string $expected) {
        expect(HtmlForm::restore($source, $translated))->toBe($expected);
    })->with([
        'br self-closed' => ['<p>a<br/>b</p>', '<p>x<br>y</p>', '<p>x<br/>y</p>'],
        'br with a space' => ['<p>a<br />b</p>', '<p>x<br/>y</p>', '<p>x<br />y</p>'],
        'br open' => ['<p>a<br>b</p>', '<p>x<br />y</p>', '<p>x<br>y</p>'],
        'img with attributes' => ['<img src="a.jpg" alt="a"/>', '<img src="a.jpg" alt="a">', '<img src="a.jpg" alt="a"/>'],
        'tags of both forms' => ['<p>a<br>b<br/>c</p>', '<p>x<br>y<br>z</p>', '<p>x<br>y<br/>z</p>'],
        'another number of tags' => ['<p>a<br/>b<br>c</p>', '<p>x<br>y</p>', '<p>x<br/>y</p>'],
        'two tags' => ['<p>a<br/>b<br/>c</p>', '<p>x<br>y<br>z</p>', '<p>x<br/>y<br/>z</p>'],
        'a tag that the source does not have' => ['<p>a</p>', '<p>x<br>y</p>', '<p>x<br>y</p>'],
        'a tag that is not void' => ['<p>a<b>b</b></p>', '<p>x<b>y</b></p>', '<p>x<b>y</b></p>'],
    ]);

    it('gives the white space around the text of the source', function () {
        expect(HtmlForm::restore("\n<p>a</p>\n", '<p>x</p>'))->toBe("\n<p>x</p>\n");
        expect(HtmlForm::restore('<p>a</p>', "  <p>x</p>\n"))->toBe('<p>x</p>');
    });
});
