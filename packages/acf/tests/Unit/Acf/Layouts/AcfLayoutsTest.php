<?php

declare(strict_types=1);

use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Acf\Layouts\AcfLayouts;
use Studiometa\Foehn\Attributes\AsAcfBlock;
use Studiometa\Foehn\Attributes\AsAcfLayout;
use Tests\Fixtures\AcfBlockFixture;
use Tests\Fixtures\AcfLayoutFixture;
use Tests\Fixtures\InvalidAcfBlockFixture;
use Tests\Fixtures\InvalidAcfLayoutFixture;
use Tests\Fixtures\NestingAcfLayoutFixture;
use Tests\Fixtures\NoAttributeFixture;
use Tests\Fixtures\SelfNestingAcfLayoutFixture;

/**
 * Build a field group with one flexible content field, `sections`, that accepts these classes.
 *
 * @param class-string ...$classNames
 * @return array<string, mixed> The built flexible content field
 */
function buildSections(string ...$classNames): array
{
    $fields = new FieldsBuilder('page_sections');
    $fields->addFlexibleContent('sections')->addLayouts(AcfLayouts::of(...$classNames));

    return $fields->build()['fields'][0];
}

describe('AcfLayouts', function () {
    it('names each layout after its attribute and labels it with its title', function () {
        $layouts = buildSections(AcfLayoutFixture::class, AcfBlockFixture::class)['layouts'];

        expect(array_column($layouts, 'name'))->toBe(['quote', 'testimonial']);
        expect(array_column($layouts, 'label'))->toBe(['Quote', 'Testimonial']);
    });

    it('gives each layout the fields of its class', function () {
        $layouts = buildSections(AcfLayoutFixture::class, AcfBlockFixture::class)['layouts'];

        expect(array_column($layouts[0]['sub_fields'], 'name'))->toBe(['text', 'source']);
        expect(array_column($layouts[1]['sub_fields'], 'name'))->toBe(['quote']);
    });

    it('makes the keys from the layout name, not from the class or its builder', function () {
        $layout = buildSections(AcfLayoutFixture::class)['layouts'][0];

        expect($layout['key'])->toBe('field_page_sections_sections_quote');
        expect(array_column($layout['sub_fields'], 'key'))->toBe([
            'field_page_sections_sections_quote_text',
            'field_page_sections_sections_quote_source',
        ]);
    });

    it('builds a flexible content field inside a layout', function () {
        $columns = buildSections(NestingAcfLayoutFixture::class)['layouts'][0];
        $items = $columns['sub_fields'][0];

        expect($items['type'])->toBe('flexible_content');
        expect(array_column($items['layouts'], 'name'))->toBe(['quote', 'testimonial']);
        expect($items['layouts'][0]['key'])->toBe('field_page_sections_sections_columns_items_quote');
    });

    it('gives one layout for addLayout() with arguments', function () {
        $fields = new FieldsBuilder('page_sections');
        $fields
            ->addFlexibleContent('sections')
            ->addLayout(AcfLayouts::layout(AcfLayoutFixture::class), ['display' => 'row', 'max' => 1]);

        $layout = $fields->build()['fields'][0]['layouts'][0];

        expect($layout['name'])->toBe('quote');
        expect($layout['label'])->toBe('Quote');
        expect($layout['display'])->toBe('row');
        expect($layout['max'])->toBe(1);
    });

    it('refuses two layouts with the same name', function () {
        AcfLayouts::of(AcfLayoutFixture::class, AcfLayoutFixture::class);
    })->throws(InvalidArgumentException::class, 'Two layouts of the same flexible content field are named "quote"');

    it('refuses a layout whose fields contain the layout itself', function () {
        AcfLayouts::of(SelfNestingAcfLayoutFixture::class);
    })->throws(LogicException::class, 'contain a flexible content field with the layout loop itself');

    it('builds again after a refused layout', function () {
        try {
            AcfLayouts::of(SelfNestingAcfLayoutFixture::class);
        } catch (LogicException) {
        }

        expect(buildSections(AcfLayoutFixture::class)['layouts'])->toHaveCount(1);
    });

    it('refuses a class that is not a layout', function (string $className) {
        AcfLayouts::of($className);
    })
        ->with([
            'no attribute' => NoAttributeFixture::class,
            '#[AsAcfLayout] without the interface' => InvalidAcfLayoutFixture::class,
            '#[AsAcfBlock] without the interface' => InvalidAcfBlockFixture::class,
            'a class that does not exist' => 'Tests\\Fixtures\\MissingLayout',
        ])
        ->throws(InvalidArgumentException::class);

    it('reads the attribute of a layout and of a block', function () {
        expect(AcfLayouts::attribute(AcfLayoutFixture::class))->toBeInstanceOf(AsAcfLayout::class);
        expect(AcfLayouts::attribute(AcfBlockFixture::class))->toBeInstanceOf(AsAcfBlock::class);
    });
});
