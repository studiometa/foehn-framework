<?php

declare(strict_types=1);

namespace Demo\Fields;

use Demo\Blocks\KeyFigureBlock;
use Demo\Layouts\PullQuoteLayout;
use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Acf\Layouts\AcfLayouts;
use Studiometa\Foehn\Attributes\AsAcfFieldGroup;
use Studiometa\Foehn\Contracts\AcfFieldGroupInterface;
use Studiometa\Foehn\Translations\TranslationMode;

/**
 * Sections — a small page builder on pages, from studiometa/foehn-acf.
 *
 * One flexible content field with two layouts: `PullQuoteLayout`, an #[AsAcfLayout]
 * class, and `KeyFigureBlock`, an ACF block used as a layout. `pages/page.twig`
 * renders the rows with `flexible(post, 'sections')`.
 *
 * Flexible content needs ACF Pro. The demo runs the free plugin, so the editor does not
 * show the field and pages have no sections; with ACF Pro, they do.
 *
 * Translation: `TranslateOnce`. A page of sections is a design, and the German page can have other
 * sections than the English one: an editor adds, removes and reorders the sections of the German page.
 * Føhn copies and translates the sections when it creates the German page. After that, the German page
 * owns them, and a change of the English sections does not reach it, and does not make the page
 * outdated. With `Translate`, the German page would mirror the English one, and an editor could not
 * change its sections. The text in the layouts is `TranslateOnce` too (see PullQuoteLayout and
 * KeyFigureBlock).
 */
#[AsAcfFieldGroup(name: 'page_sections', title: 'Sections', location: ['post_type' => 'page'])]
final class PageSectionsFields implements AcfFieldGroupInterface
{
    public static function fields(): FieldsBuilder
    {
        $fields = new FieldsBuilder('page_sections');
        $fields
            ->addFlexibleContent('sections', [
                'label' => 'Sections',
                'button_label' => 'Add a section',
                'translation' => TranslationMode::TranslateOnce,
            ])
            ->addLayouts(AcfLayouts::of(PullQuoteLayout::class, KeyFigureBlock::class));

        return $fields;
    }
}
