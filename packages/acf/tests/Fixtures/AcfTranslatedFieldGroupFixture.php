<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Attributes\AsAcfFieldGroup;
use Studiometa\Foehn\Contracts\AcfFieldGroupInterface;
use Studiometa\Foehn\Translations\TranslationMode;

#[AsAcfFieldGroup(
    name: 'translated_fields',
    title: 'Translated',
    location: ['post_type' => 'page'],
    translation: TranslationMode::Copy,
)]
final class AcfTranslatedFieldGroupFixture implements AcfFieldGroupInterface
{
    public static function fields(): FieldsBuilder
    {
        $builder = new FieldsBuilder('translated_fields');
        $builder->addTab('Content');
        $builder->addText('title', ['translation' => TranslationMode::Translate]);
        $builder->addImage('photo');
        $builder->addText('code', ['translation' => 'ignore']);
        $builder->addText('unknown', ['translation' => 'nonsense']);
        $builder
            ->addGroup('credits', ['translation' => TranslationMode::Translate])
            ->addText('author')
            ->addText('role', ['translation' => 'copy-once'])
            ->endGroup();
        $builder
            ->addRepeater('faq')
            ->addText('question', ['translation' => TranslationMode::Translate])
            ->addTextarea('answer')
            ->endRepeater();
        $builder
            ->addFlexibleContent('sections', ['translation' => TranslationMode::TranslateOnce])
            ->addLayout('quote')
            ->addText('quote', ['translation' => 'translate'])
            ->addLayout('plain')
            ->addWysiwyg('body');

        return $builder;
    }
}
