<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Rector\V0_14_0;

/**
 * `blockPublicationOnAccessibilityIssues` moves to `PrepublishChecksConfig::$blockPublication`.
 */
final class MovePrepublishChecksConfigRector extends MoveFoehnConfigMemberRector
{
    protected function configClass(): string
    {
        return 'Studiometa\Foehn\Config\PrepublishChecksConfig';
    }

    protected function properties(): array
    {
        return ['blockPublicationOnAccessibilityIssues' => 'blockPublication'];
    }

    protected function methods(): array
    {
        return [];
    }
}
