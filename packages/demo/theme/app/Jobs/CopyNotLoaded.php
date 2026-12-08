<?php

declare(strict_types=1);

namespace Demo\Jobs;

use RuntimeException;
use Studiometa\Foehn\Contracts\ProvidesContext;

/**
 * The small copy of a photograph did not load as an image.
 *
 * It gives the URL and the HTTP status as context, so the reporters get them with the
 * exception: `ProvidesContext`.
 */
final class CopyNotLoaded extends RuntimeException implements ProvidesContext
{
    public function __construct(
        public readonly string $url,
        public readonly int $status,
        string $reason,
    ) {
        parent::__construct(sprintf('The copy %s did not load: %s', $url, $reason));
    }

    public function context(): array
    {
        return ['url' => $this->url, 'status' => $this->status];
    }
}
