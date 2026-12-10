<?php

declare(strict_types=1);

use Studiometa\Foehn\Errors\ErrorLog;
use Studiometa\Foehn\Errors\RateLimit;

describe('RateLimit', function () {
    beforeEach(function () {
        $this->directory = errorLogDirectory();
        $this->limit = RateLimit::forLog(new ErrorLog($this->directory));
        $this->now = 1_800_000_000;
    });

    afterEach(fn() => removeErrorLogDirectory($this->directory));

    it('lets 10 entries of one fingerprint through in one minute, then refuses', function () {
        $allowed = array_map(fn(): bool => $this->limit->allow('3fa2c1b4', $this->now), range(1, 12));

        expect(array_count_values(array_map(json_encode(...), $allowed)))->toBe(['true' => 10, 'false' => 2]);
        expect($allowed[9])->toBeTrue();
        expect($allowed[10])->toBeFalse();
    });

    it('counts each fingerprint on its own', function () {
        foreach (range(1, RateLimit::PER_MINUTE) as $_) {
            $this->limit->allow('aaaaaaaa', $this->now);
        }

        expect($this->limit->allow('aaaaaaaa', $this->now))->toBeFalse();
        expect($this->limit->allow('bbbbbbbb', $this->now))->toBeTrue();
    });

    it('starts again in the next minute', function () {
        foreach (range(1, RateLimit::PER_MINUTE) as $_) {
            $this->limit->allow('aaaaaaaa', $this->now);
        }

        expect($this->limit->allow('aaaaaaaa', $this->now))->toBeFalse();
        expect($this->limit->allow('aaaaaaaa', $this->now + 60))->toBeTrue();
    });

    it('keeps the counts in a file beside the log, which the log does not read', function () {
        $log = new ErrorLog($this->directory);
        $this->limit->allow('aaaaaaaa', $this->now);

        expect(is_file($this->directory . '/errors-rate.json'))->toBeTrue();
        expect($log->entries())->toBe([]);
    });

    it('lets the entry through when it cannot open the file of the counts', function () {
        mkdir($this->directory . '/errors-rate.json', 0o775, true);
        set_error_handler(static fn(): bool => true);

        try {
            $allowed = array_map(fn(): bool => $this->limit->allow('aaaaaaaa', $this->now), range(1, 12));
        } finally {
            restore_error_handler();
            rmdir($this->directory . '/errors-rate.json');
        }

        expect(array_unique($allowed))->toBe([true]);
    });
});
