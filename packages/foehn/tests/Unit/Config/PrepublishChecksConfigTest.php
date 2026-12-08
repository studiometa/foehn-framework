<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\PrepublishChecksConfig;

describe('PrepublishChecksConfig', function () {
    it('only warns about accessibility issues by default', function () {
        expect(new PrepublishChecksConfig()->blockPublication)->toBeFalse();
    });

    it('blocks publication when a project asks for it', function () {
        expect(new PrepublishChecksConfig(blockPublication: true)->blockPublication)->toBeTrue();
    });
});
