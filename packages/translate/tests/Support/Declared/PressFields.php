<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Tests\Support\Declared;

use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Attributes\AsAcfFieldGroup;
use Studiometa\Foehn\Contracts\AcfFieldGroupInterface;
use Studiometa\Foehn\Translations\TranslationMode;

#[AsAcfFieldGroup(name: 'press', title: 'Press', location: ['post_type' => 'project'])]
final class PressFields implements AcfFieldGroupInterface
{
    public static function fields(): FieldsBuilder
    {
        $fields = new FieldsBuilder('press');
        $fields->addTab('Quote');
        $fields->addTextarea('press_quote', ['translation' => TranslationMode::Translate]);
        $fields->addText('press_source');
        $fields
            ->addGroup('press_link', ['translation' => 'copy'])
            ->addLink('link', ['translation' => TranslationMode::Translate])
            ->addSelect('style')
            ->endGroup();
        $fields->addImage('press_photo', ['translation' => 'copy']);
        $fields
            ->addRepeater('faq', ['translation' => TranslationMode::Translate])
            ->addText('question', ['translation' => TranslationMode::Translate])
            ->addTextarea('answer')
            ->endRepeater();
        $fields
            ->addFlexibleContent('sections', ['translation' => TranslationMode::TranslateOnce])
            ->addLayout('quote')
            ->addText('quote', ['translation' => TranslationMode::TranslateOnce])
            ->addText('byline')
            ->addLayout('picture')
            ->addImage('photo', ['translation' => TranslationMode::Copy]);

        return $fields;
    }
}
