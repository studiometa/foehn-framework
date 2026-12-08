<?php

declare(strict_types=1);

namespace App\Hooks;

use Studiometa\Foehn\Attributes\AsFilter;
use Studiometa\Foehn\PageCache\ServerConfig\BucketOrigin;

final class MediaCacheKey
{
    #[AsFilter('app/media_cache_key', acceptedArgs: 2)]
    public function key(string $key, string $objectKey): string
    {
        $origin = BucketOrigin::fromEnvironment();

        return $origin === null ? $key : $this->keyFor($origin, $objectKey);
    }

    private function keyFor(\Studiometa\Foehn\PageCache\ServerConfig\BucketOrigin $origin, string $objectKey): string
    {
        return $origin->host . '/' . $origin->prefix . $objectKey;
    }
}
