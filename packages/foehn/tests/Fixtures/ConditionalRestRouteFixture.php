<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Studiometa\Foehn\Attributes\AsRestRoute;
use WP_REST_Request;

final class ConditionalRestRouteFixture
{
    #[AsRestRoute(namespace: 'test/v1', route: '/on', method: 'POST', permission: 'public', when: 'isOn')]
    public function on(WP_REST_Request $request): array
    {
        return [];
    }

    #[AsRestRoute(namespace: 'test/v1', route: '/off', method: 'POST', permission: 'public', when: 'isOff')]
    public function off(WP_REST_Request $request): array
    {
        return [];
    }

    public function isOn(): bool
    {
        return true;
    }

    public function isOff(): bool
    {
        return false;
    }
}
