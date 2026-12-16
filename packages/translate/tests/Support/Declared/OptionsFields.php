<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Tests\Support\Declared;

use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Attributes\AsAcfFieldGroup;
use Studiometa\Foehn\Contracts\AcfFieldGroupInterface;

/**
 * Full ACF location format, on an options page: the fields are not post meta.
 */
#[AsAcfFieldGroup(name: 'site_options', title: 'Site', location: [[['param' => 'options_page', 'operator' => '==', 'value' => 'site']]])]
final class OptionsFields implements AcfFieldGroupInterface
{
    public static function fields(): FieldsBuilder
    {
        $fields = new FieldsBuilder('site_options');
        $fields->addText('banner');

        return $fields;
    }
}
