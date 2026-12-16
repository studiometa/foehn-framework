<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Acf\Fragments;

use StoutLogic\AcfBuilder\FieldsBuilder;

/**
 * Reusable button/link field fragment.
 *
 * Creates the following fields:
 * - link (link)
 * - style (select)
 * - size (select) - optional
 *
 * The name does not prefix them: add the fragment inside a group, for example
 * `addGroup('cta')->addFields(new ButtonLinkBuilder())`.
 */
final class ButtonLinkBuilder extends FieldsBuilder
{
    /**
     * @param string $name Name of the fragment's own builder. It does not prefix the field names
     * @param string $label Field group label
     * @param array<string, string> $styles Available button styles
     * @param array<string, string>|null $sizes Available button sizes (null to disable)
     * @param bool $required Whether the link field is required
     */
    public function __construct(
        string $name = 'button',
        string $label = 'Button',
        array $styles = [
            'primary' => 'Primary',
            'secondary' => 'Secondary',
            'outline' => 'Outline',
        ],
        ?array $sizes = [
            'small' => 'Small',
            'medium' => 'Medium',
            'large' => 'Large',
        ],
        bool $required = false,
    ) {
        parent::__construct($name, ['label' => $label]);

        $this->addLink('link', [
            'label' => 'Link',
            'required' => $required,
            'return_format' => 'array',
            // The title is text. The URL and the target are kept.
            'translation' => 'translate',
        ])->addSelect('style', [
            'label' => 'Style',
            'choices' => $styles,
            'default_value' => array_key_first($styles),
            // A key of the list, and not a label.
            'translation' => 'copy',
        ]);

        if ($sizes !== null) {
            $this->addSelect('size', [
                'label' => 'Size',
                'choices' => $sizes,
                'default_value' => 'medium',
                'translation' => 'copy',
            ]);
        }
    }
}
