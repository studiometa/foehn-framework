<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Tests\Support\Declared;

use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Attributes\AsAcfFieldGroup;
use Studiometa\Foehn\Contracts\AcfFieldGroupInterface;
use Studiometa\Foehn\Translations\TranslationMode;

#[AsAcfFieldGroup(name: 'genre_fields', title: 'Genre', location: ['taxonomy' => 'genre'], translation: TranslationMode::Translate)]
final class TermFields implements AcfFieldGroupInterface
{
    public static function fields(): FieldsBuilder
    {
        $fields = new FieldsBuilder('genre_fields');
        $fields->addText('accent');

        return $fields;
    }
}
