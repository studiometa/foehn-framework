<?php

declare(strict_types=1);

use Studiometa\Foehn\Logging\ErrorLogLogger;

describe('ErrorLogLogger', function () {
    beforeEach(function () {
        $this->file = sys_get_temp_dir() . '/foehn-tests/error-log-logger-' . bin2hex(random_bytes(4)) . '.log';
        is_dir(dirname($this->file)) || mkdir(dirname($this->file), 0o777, true);
    });

    afterEach(function () {
        is_file($this->file) && unlink($this->file);
    });

    it('writes each message to error_log() with the [foehn] prefix, whatever the level', function () {
        $previous = ini_set('error_log', $this->file);

        try {
            $logger = new ErrorLogLogger();
            $logger->warning("section 'posts' is declared more than once", ['section' => 'posts']);
            $logger->error('section rendering: Boom');
            $logger->log('debug', new class implements Stringable {
                public function __toString(): string
                {
                    return 'image 404 : missing';
                }
            });
        } finally {
            ini_set('error_log', (string) $previous);
        }

        $lines = array_map(
            static fn(string $line): string => (string) preg_replace('/^\[[^\]]+\] /', '', $line),
            file($this->file, FILE_IGNORE_NEW_LINES) ?: [],
        );

        expect($lines)->toBe([
            "[foehn] section 'posts' is declared more than once",
            '[foehn] section rendering: Boom',
            '[foehn] image 404 : missing',
        ]);
    });

    it('writes the message of each level method', function () {
        $levels = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];
        $previous = ini_set('error_log', $this->file);

        try {
            $logger = new ErrorLogLogger();

            foreach ($levels as $level) {
                $logger->{$level}($level . ' message');
            }
        } finally {
            ini_set('error_log', (string) $previous);
        }

        $lines = array_map(
            static fn(string $line): string => (string) preg_replace('/^\[[^\]]+\] /', '', $line),
            file($this->file, FILE_IGNORE_NEW_LINES) ?: [],
        );

        expect($lines)->toBe(array_map(static fn(string $level): string => "[foehn] {$level} message", $levels));
    });

    it('loads and logs when a plugin loaded psr/log v1, v2 or v3 first', function (int $version) {
        $command = sprintf(
            '%s %s %d %s 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg(dirname(__DIR__, 2) . '/Fixtures/PsrLog/log-with.php'),
            $version,
            escapeshellarg($this->file),
        );

        exec($command, $output, $status);

        expect($status)->toBe(0, implode("\n", $output));
        expect(file_get_contents($this->file))
            ->toContain('[foehn] emergency message')
            ->toContain('[foehn] debug message')
            ->toContain('[foehn] log message');
    })->with([1, 2, 3]);
});
