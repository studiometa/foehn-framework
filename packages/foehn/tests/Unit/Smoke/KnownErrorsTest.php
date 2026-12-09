<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\FailOn;
use Studiometa\Foehn\Smoke\KnownErrors;

describe('FailOn', function () {
    it('fails on a warning and above by default, and reports a deprecation and a notice', function () {
        $failOn = FailOn::fromLevel(FailOn::DEFAULT);

        expect($failOn?->fails('deprecated'))->toBeFalse();
        expect($failOn?->fails('notice'))->toBeFalse();
        expect($failOn?->fails('warning'))->toBeTrue();
        expect($failOn?->fails('exception'))->toBeTrue();
        expect($failOn?->fails('fatal'))->toBeTrue();
    });

    it('gives exceptions and fatal errors the same rank', function () {
        expect(FailOn::fromLevel('exception')?->fails('fatal'))->toBeTrue();
        expect(FailOn::fromLevel('fatal')?->fails('exception'))->toBeTrue();
        expect(FailOn::fromLevel('fatal')?->fails('warning'))->toBeFalse();
    });

    it('fails on everything from deprecated, and on a level it does not know', function () {
        expect(FailOn::fromLevel('deprecated')?->fails('deprecated'))->toBeTrue();
        expect(FailOn::fromLevel('fatal')?->fails('something-new'))->toBeTrue();
    });

    it('refuses a level it does not know', function () {
        expect(FailOn::fromLevel('error'))->toBeNull();
        expect(FailOn::levels())->toBe(['deprecated', 'notice', 'warning', 'exception', 'fatal']);
    });
});

describe('KnownErrors', function () {
    it('reads the fingerprints and their reasons', function () {
        $known = KnownErrors::fromJson(
            '[{"fingerprint": "3fa2c1b4", "reason": "A plugin warns on PHP 8.5."}, {"fingerprint": "00aa11bb", "reason": " Fixed upstream "}]',
        );

        expect($known)->toBeInstanceOf(KnownErrors::class);
        expect($known->reason('3fa2c1b4'))->toBe('A plugin warns on PHP 8.5.');
        expect($known->reason('00aa11bb'))->toBe('Fixed upstream');
        expect($known->reason('ffffffff'))->toBeNull();
        expect($known->reason(null))->toBeNull();
    });

    it('gives the entries that matched no error', function () {
        $known = KnownErrors::fromJson(
            '[{"fingerprint": "3fa2c1b4", "reason": "A"}, {"fingerprint": "00aa11bb", "reason": "B"}]',
        );

        expect($known->unused(['3fa2c1b4', 'cccccccc']))->toBe(['00aa11bb']);
    });

    it('says why a file is not valid', function (string $json, string $message) {
        expect(KnownErrors::fromJson($json))->toBe($message);
    })->with([
        'not a list' => [
            '{"fingerprint": "3fa2c1b4"}',
            'smoke-known-errors.json must be a JSON list of {"fingerprint": "…", "reason": "…"} objects.',
        ],
        'not JSON' => [
            'nope',
            'smoke-known-errors.json must be a JSON list of {"fingerprint": "…", "reason": "…"} objects.',
        ],
        'a bad fingerprint' => [
            '[{"fingerprint": "XYZ", "reason": "A"}]',
            'smoke-known-errors.json, entry 1: "fingerprint" must be 8 hexadecimal characters, as the error log gives it.',
        ],
        'no reason' => [
            '[{"fingerprint": "3fa2c1b4", "reason": "A"}, {"fingerprint": "00aa11bb"}]',
            'smoke-known-errors.json, entry 2 (00aa11bb): give a "reason".',
        ],
    ]);

    it('gives no known errors when the file is not there', function () {
        $known = KnownErrors::fromFile(sys_get_temp_dir() . '/foehn-no-such-dir/' . KnownErrors::FILE);

        expect($known)->toBeInstanceOf(KnownErrors::class);
        expect($known->reasons)->toBe([]);
    });

    it('reads a file', function () {
        $file = sys_get_temp_dir() . '/foehn-known-errors-' . bin2hex(random_bytes(4)) . '.json';
        file_put_contents($file, '[{"fingerprint": "3fa2c1b4", "reason": "A"}]');

        try {
            expect(KnownErrors::fromFile($file)->reasons)->toBe(['3fa2c1b4' => 'A']);
        } finally {
            unlink($file);
        }
    });
});
