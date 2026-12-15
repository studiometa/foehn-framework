<?php

declare(strict_types=1);

/**
 * Build a flexible content field from the layouts that `AcfLayoutsTest` wrote, and
 * render rows of it with the `flexible()` Twig function.
 *
 * The starter has no ACF plugin, and flexible content needs ACF Pro, which CI cannot
 * install. So the fixture gives `flexible()` the rows as `get_field()` gives them,
 * and builds the field with acf-builder, which needs no plugin. What it proves is the
 * part of Føhn: the discovery of the layouts, the Twig function of the package, the
 * container, the templates.
 *
 * Run by `AcfLayoutsTest` through `wp eval-file`. One line of JSON, because
 * `Site::wp()` hands back the last line of a command.
 */

use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Acf\Layouts\AcfLayouts;
use Timber\Timber;

$fields = new FieldsBuilder('smoke_page');
$fields->addFlexibleContent('sections')->addLayouts(AcfLayouts::of(
    'App\\Layouts\\SmokeQuoteLayout',
    'App\\Blocks\\SmokeBannerBlock',
));
$layouts = $fields->build()['fields'][0]['layouts'];

$html = Timber::compile_string('{{ flexible(sections) }}', [
    'sections' => [
        [
            'acf_fc_layout' => 'smoke_quote',
            'text' => 'a quote',
            'items' => [['acf_fc_layout' => 'smoke-banner', 'title' => 'Nested banner']],
        ],
        ['acf_fc_layout' => 'smoke-banner', 'title' => 'Top banner'],
        ['acf_fc_layout' => 'no-such-layout'],
    ],
]);

echo json_encode([
    'layouts' => array_column($layouts, 'label', 'name'),
    'html' => str_replace("\n", '', is_string($html) ? $html : ''),
]);
