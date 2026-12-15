<?php

declare(strict_types=1);

namespace Demo\Layouts;

use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Attributes\AsAcfLayout;
use Studiometa\Foehn\Contracts\AcfLayoutInterface;

/**
 * Pull quote — a layout of the `sections` field of a page, from studiometa/foehn-acf.
 *
 * `flexible(post, 'sections')` in `pages/page.twig` renders each row of the layout
 * with `templates/flexible/pull-quote.twig`, the default template of the name.
 */
#[AsAcfLayout(name: 'pull-quote', title: 'Pull quote')]
final class PullQuoteLayout implements AcfLayoutInterface
{
    public static function fields(): FieldsBuilder
    {
        $fields = new FieldsBuilder('pull_quote');
        $fields->addTextarea('quote', ['label' => 'Quote', 'rows' => 3]);
        $fields->addText('attribution', ['label' => 'Attribution']);

        return $fields;
    }

    /**
     * @param array{name: string, index: int, id: string} $layout
     * @param array<string, mixed> $fields
     * @return array<string, string>
     */
    public function compose(array $layout, array $fields): array
    {
        return [
            'quote' => trim((string) ($fields['quote'] ?? '')),
            'attribution' => trim((string) ($fields['attribution'] ?? '')),
        ];
    }
}
