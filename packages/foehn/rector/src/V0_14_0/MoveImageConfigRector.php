<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Rector\V0_14_0;

/**
 * `imageTransformer` moves to `ImageConfig::$transformer`.
 */
final class MoveImageConfigRector extends MoveFoehnConfigMemberRector
{
    protected function configClass(): string
    {
        return 'Studiometa\Foehn\Config\ImageConfig';
    }

    protected function properties(): array
    {
        return ['imageTransformer' => 'transformer'];
    }

    protected function methods(): array
    {
        return [];
    }
}
