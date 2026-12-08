<?php

declare(strict_types=1);

use Demo\Jobs\FlushPageCacheAtNewYear;
use Studiometa\Foehn\Attributes\AsCron;

describe('Cron jobs', function () {
    it('flushes the page cache at midnight on 1 January, on a cron expression', function () {
        $cron = new ReflectionClass(FlushPageCacheAtNewYear::class)->getAttributes(AsCron::class)[0]->newInstance();

        expect($cron->expression)->toBe('0 0 1 1 *');
        expect($cron->intervalSeconds)->toBeNull();
    });

    it('asks for a Sentry cron monitor, with the slug from its hook', function () {
        $cron = new ReflectionClass(FlushPageCacheAtNewYear::class)->getAttributes(AsCron::class)[0]->newInstance();

        expect($cron->monitor)->toBeTrue();
    });
});
