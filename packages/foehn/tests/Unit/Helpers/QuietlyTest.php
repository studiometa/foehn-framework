<?php

declare(strict_types=1);

use Studiometa\Foehn\Helpers\Quietly;

describe('Quietly', function () {
    it('changes the warning of a failed filesystem call into its return value', function () {
        $missing = sys_get_temp_dir() . '/foehn-quietly-missing-' . uniqid();

        $result = withoutWarnings(static fn() => Quietly::run(static fn(): bool => unlink($missing)));

        expect($result)->toBeFalse();
    });

    it('gives the error handler back after a call, also after a call that throws', function () {
        $handler = static fn(): bool => true;
        set_error_handler($handler);

        try {
            expect(static fn() => Quietly::run(static fn() => throw new RuntimeException('boom')))
                ->toThrow(RuntimeException::class);

            expect(set_error_handler(null))->toBe($handler);
            restore_error_handler();
        } finally {
            restore_error_handler();
        }
    });
});
