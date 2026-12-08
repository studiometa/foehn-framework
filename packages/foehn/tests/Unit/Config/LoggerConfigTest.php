<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\LoggerConfig;
use Tests\Fixtures\Logging\RecordingLogger;

describe('LoggerConfig', function () {
    it('has no logger by default', function () {
        expect(new LoggerConfig()->logger)->toBeNull();
    });

    it('keeps the logger of the project', function () {
        expect(new LoggerConfig(logger: RecordingLogger::class)->logger)->toBe(RecordingLogger::class);
    });
});
