<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Bergamot;

/**
 * The platform of the engine binary. Only Linux has one, for x86_64 and arm64.
 */
final class Platform
{
    /**
     * @return string|null `linux-x86_64`, `linux-arm64`, or null when no binary exists for the system.
     */
    public static function detect(?string $family = null, ?string $machine = null): ?string
    {
        $family ??= PHP_OS_FAMILY;
        $machine ??= php_uname('m');

        if ($family !== 'Linux') {
            return null;
        }

        return match (strtolower($machine)) {
            'x86_64', 'amd64' => 'linux-x86_64',
            'aarch64', 'arm64' => 'linux-arm64',
            default => null,
        };
    }
}
