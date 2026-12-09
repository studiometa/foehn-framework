<?php

declare(strict_types=1);

namespace App\Blocks;

use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Attributes\AsAcfBlock;
use Studiometa\Foehn\Attributes\AsBlockPattern;
use Studiometa\Foehn\Contracts\AcfBlockInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;

#[AsAcfBlock(name: 'card', title: 'Card', template: 'blocks/card', postTypes: ['page'])]
final readonly class CardBlock implements AcfBlockInterface
{
    public function __construct(
        private ViewEngineInterface $view,
    ) {}

    public static function fields(): FieldsBuilder
    {
        return new FieldsBuilder('card');
    }

    public function compose(array $block, array $fields): array
    {
        return $fields;
    }

    public function render(array $context, bool $isPreview = false): string
    {
        return $this->view->render('blocks/card', $context);
    }
}

// The `template` argument of `#[AsBlockPattern]` stays.
#[AsBlockPattern(name: 'theme/card-grid', title: 'Card grid', template: 'patterns/card-grid')]
final class CardGridPattern {}
