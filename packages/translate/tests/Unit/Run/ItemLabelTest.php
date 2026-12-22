<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Content\Outcome;
use Studiometa\Foehn\Translate\Run\ItemLabel;

describe('ItemLabel', function () {
    it('names an item with its title and its type', function () {
        expect(ItemLabel::name('post', 34, ItemLabel::detail('About', 'page')))->toBe('post 34 "About" (page)');
    });

    it('names an item with no detail by its id', function () {
        expect(ItemLabel::name('option', 'string:blogname', ''))->toBe('option string:blogname');
    });

    it('reads the HTML entities and the spaces of a title', function () {
        expect(ItemLabel::detail("Tom &amp; \n  Jerry's &#8217;", 'post'))->toBe('"Tom & Jerry\'s ’" (post)');
    });

    it('cuts a long title', function () {
        $detail = ItemLabel::detail(str_repeat('a', 60), 'page');

        expect($detail)->toBe('"' . str_repeat('a', 39) . '…" (page)');
    });

    it('gives the type of an item with no title, and the title of an item with no type', function () {
        expect(ItemLabel::detail('', 'page'))->toBe('(page)');
        expect(ItemLabel::detail('Main menu'))->toBe('"Main menu"');
        expect(ItemLabel::detail(''))->toBe('');
    });

    it('names the translation: created as, updated in', function () {
        expect(ItemLabel::target(Outcome::Created, 'post', 89))->toBe(' as post 89');
        expect(ItemLabel::target(Outcome::Updated, 'post', 89))->toBe(' in post 89');
        expect(ItemLabel::target(Outcome::Completed, 'term', 12))->toBe(' in term 12');
        expect(ItemLabel::target(Outcome::Created, 'option', null))->toBe('');
    });
});
