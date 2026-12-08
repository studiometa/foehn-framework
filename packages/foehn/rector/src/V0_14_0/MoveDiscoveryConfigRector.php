<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Rector\V0_14_0;

/**
 * `discoveryCacheStrategy`, `discoveryCachePath`, `isDiscoveryCacheEnabled()` and
 * `getDiscoveryCachePath()` move to `DiscoveryConfig`, with shorter names.
 */
final class MoveDiscoveryConfigRector extends MoveFoehnConfigMemberRector
{
    protected function configClass(): string
    {
        return 'Studiometa\Foehn\Config\DiscoveryConfig';
    }

    protected function properties(): array
    {
        return [
            'discoveryCacheStrategy' => 'cacheStrategy',
            'discoveryCachePath' => 'cachePath',
        ];
    }

    protected function methods(): array
    {
        return [
            'isDiscoveryCacheEnabled' => 'isCacheEnabled',
            'getDiscoveryCachePath' => 'getCachePath',
        ];
    }
}
