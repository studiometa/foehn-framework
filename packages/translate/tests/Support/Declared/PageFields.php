<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Tests\Support\Declared;

use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Attributes\AsAcfFieldGroup;
use Studiometa\Foehn\Contracts\AcfFieldGroupInterface;
use Studiometa\Foehn\Translations\TranslationMode;

/**
 * Full ACF location format, on pages.
 */
#[AsAcfFieldGroup(name: 'page_fields', title: 'Page', location: [[['param' => 'page_template', 'operator' => '==', 'value' => 'default']]])]
final class PageFields implements AcfFieldGroupInterface
{
    public static function fields(): FieldsBuilder
    {
        $fields = new FieldsBuilder('page_fields');
        $fields->addText('lead', ['translation' => TranslationMode::Translate]);

        return $fields;
    }
}
