<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Rector\V0_14_0;

/**
 * `recordErrors`, `recordBrowserErrors`, `recordsErrors()` and `recordsBrowserErrors()`
 * move to `ErrorsConfig`, with the same names.
 */
final class MoveErrorsConfigRector extends MoveFoehnConfigMemberRector
{
    protected function configClass(): string
    {
        return 'Studiometa\Foehn\Config\ErrorsConfig';
    }

    protected function properties(): array
    {
        return [
            'recordErrors' => 'recordErrors',
            'recordBrowserErrors' => 'recordBrowserErrors',
        ];
    }

    protected function methods(): array
    {
        return [
            'recordsErrors' => 'recordsErrors',
            'recordsBrowserErrors' => 'recordsBrowserErrors',
        ];
    }
}
