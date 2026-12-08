<?php

declare(strict_types=1);

use Demo\Reporters\LogReporter;
use Studiometa\Foehn\Contracts\ExceptionReporter;

describe('LogReporter', function () {
    beforeEach(function () {
        $this->file = sys_get_temp_dir() . '/demo-log-reporter-' . bin2hex(random_bytes(4)) . '.log';
        $this->previous = ini_set('error_log', $this->file);
    });

    afterEach(function () {
        ini_set('error_log', (string) $this->previous);

        if (is_file($this->file)) {
            unlink($this->file);
        }
    });

    it('is a reporter that discovery finds', function () {
        $class = new ReflectionClass(LogReporter::class);

        expect($class->implementsInterface(ExceptionReporter::class))->toBeTrue();
        expect($class->isAbstract())->toBeFalse();
    });

    it('writes the exception and its context to the PHP log, on one line', function () {
        new LogReporter()->report(new RuntimeException('The copy is empty.'), [
            'source' => 'report',
            'attachment' => 7,
        ]);

        $log = (string) file_get_contents($this->file);

        expect($log)->toContain('[demo] Reported RuntimeException: The copy is empty. in ');
        expect($log)->toContain('{"source":"report","attachment":7}');
        expect(substr_count(trim($log), "\n"))->toBe(0);
    });
});
