<?php

declare(strict_types=1);

use Demo\Blocks\KeyFigureBlock;
use Demo\Fields\PageSectionsFields;
use Demo\Layouts\PullQuoteLayout;
use Studiometa\Foehn\Attributes\AsAcfBlock;
use Studiometa\Foehn\Attributes\AsAcfFieldGroup;
use Studiometa\Foehn\Attributes\AsAcfLayout;

describe('PageSectionsFields', function () {
    it('is an ACF field group on pages', function () {
        $attr = new ReflectionClass(PageSectionsFields::class)->getAttributes(AsAcfFieldGroup::class)[0]->newInstance();

        expect($attr->location)->toBe(['post_type' => 'page']);
    });

    it('accepts a pull quote layout and the key figure block in its flexible content field', function () {
        $sections = PageSectionsFields::fields()->build()['fields'][0];

        expect($sections['name'])->toBe('sections');
        expect($sections['type'])->toBe('flexible_content');
        expect(array_column($sections['layouts'], 'label', 'name'))->toBe([
            'pull-quote' => 'Pull quote',
            'key-figure' => 'Key figure',
        ]);
        expect(array_column($sections['layouts'][1]['sub_fields'], 'name'))->toBe(['figure', 'caption']);
    });
});

describe('PullQuoteLayout', function () {
    it('renders with flexible/pull-quote', function () {
        $attr = new ReflectionClass(PullQuoteLayout::class)->getAttributes(AsAcfLayout::class)[0]->newInstance();

        expect($attr->getTemplate())->toBe('flexible/pull-quote');
    });

    it('trims the quote and the attribution', function () {
        expect(new PullQuoteLayout()->compose(
            ['name' => 'pull-quote', 'index' => 0, 'id' => 'layout-1'],
            ['quote' => " Light first. \n", 'attribution' => ' A visitor '],
        ))->toBe(['quote' => 'Light first.', 'attribution' => 'A visitor']);
    });
});

describe('KeyFigureBlock', function () {
    it('is the acf/key-figure block', function () {
        $attr = new ReflectionClass(KeyFigureBlock::class)->getAttributes(AsAcfBlock::class)[0]->newInstance();

        expect($attr->getFullName())->toBe('acf/key-figure');
    });

    it('renders blocks/key-figure with its figure and caption', function () {
        $view = createFakeViewEngine(fn(string $template, array $context) => $context['figure'] . ' ' . $context['caption']);
        $block = new KeyFigureBlock($view);

        $html = $block->render($block->compose([], ['figure' => ' 120 ', 'caption' => 'prints']));

        expect($html)->toBe('120 prints');
        expect($view->templates)->toBe(['blocks/key-figure']);
    });
});
