<?php

declare(strict_types=1);

namespace Demo\Blocks;

use Studiometa\Foehn\Attributes\AsBlockStyle;
use Studiometa\Foehn\Attributes\AsBlockVariation;

/**
 * Field note — a block style and a block variation of the core group block.
 *
 * The style gives a group the look of a note in the margin of a notebook. The
 * variation puts a "Field note" item in the inserter: an `aside` group with the style
 * and one paragraph. Both are registered on the server, so the demo writes no editor
 * JavaScript for them. The class needs no body: the attributes are the declaration.
 */
#[AsBlockStyle(
    block: 'core/group',
    name: 'field-note',
    label: 'Field note',
    inlineStyle: '.wp-block-group.is-style-field-note { border-left: 2px solid currentColor; padding-left: 1rem; font-style: italic; }',
)]
#[AsBlockVariation(
    block: 'core/group',
    name: 'field-note',
    title: 'Field note',
    description: 'A short note in the margin, beside the text.',
    icon: 'edit',
    keywords: ['note', 'aside', 'margin'],
    attributes: ['tagName' => 'aside', 'className' => 'is-style-field-note'],
    innerBlocks: [['core/paragraph', ['placeholder' => 'Write the note.']]],
    scope: ['inserter', 'transform'],
    isActive: ['className'],
)]
final class FieldNote {}
