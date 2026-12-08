<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Rector\V0_14_0;

/**
 * `traceRequests` and `tracesRequests()` move to `TraceConfig`, with the same names.
 */
final class MoveTraceConfigRector extends MoveFoehnConfigMemberRector
{
    protected function configClass(): string
    {
        return 'Studiometa\Foehn\Config\TraceConfig';
    }

    protected function properties(): array
    {
        return ['traceRequests' => 'traceRequests'];
    }

    protected function methods(): array
    {
        return ['tracesRequests' => 'tracesRequests'];
    }
}
