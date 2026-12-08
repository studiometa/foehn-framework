<?php

declare(strict_types=1);

use Studiometa\Foehn\Kernel;
use Tests\Fixtures\Reporters\RecordingReporter;
use Tests\Fixtures\Reporters\ReportLog;

use function Studiometa\Foehn\app;
use function Studiometa\Foehn\report;

describe('helpers', function () {
    afterEach(function () {
        Kernel::reset();
    });

    describe('app()', function () {
        it('throws exception when kernel not booted', function () {
            expect(fn() => app())->toThrow(RuntimeException::class, 'Kernel not booted. Call Kernel::boot() first.');
        });

        it('throws exception when getting class before boot', function () {
            expect(fn() => app(stdClass::class))
                ->toThrow(RuntimeException::class, 'Kernel not booted. Call Kernel::boot() first.');
        });
    });

    describe('report()', function () {
        afterEach(function () {
            ReportLog::$reports = [];
            wp_stub_reset();
        });

        it('gives the exception to the reporters, with the context and source: report', function () {
            Kernel::boot(testFixturePath('Reporters'));

            report(new RuntimeException('Caught'), ['order' => 7, 'source' => 'mine']);

            expect(ReportLog::$reports[0]['reporter'])->toBe(RecordingReporter::class);
            expect(ReportLog::$reports[0]['message'])->toBe('Caught');
            expect(ReportLog::$reports[0]['context'])->toBe(['order' => 7, 'source' => 'report']);
        });

        it('does not throw when the kernel is not booted', function () {
            expect(fn() => report(new RuntimeException('Too early')))->not->toThrow(Throwable::class);
            expect(ReportLog::$reports)->toBe([]);
        });
    });
});
