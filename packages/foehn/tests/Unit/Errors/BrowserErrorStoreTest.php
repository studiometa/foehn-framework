<?php

declare(strict_types=1);

use Studiometa\Foehn\Errors\BrowserErrorStore;

/**
 * An entry as BrowserEntries gives it.
 *
 * @param array<string, mixed> $fields
 * @return array<string, mixed>
 */
function browserStoreEntry(array $fields = []): array
{
    return [
        'level' => 'error',
        'class' => 'TypeError',
        'message' => 'x is undefined',
        'file' => 'dist/assets/app-B1x_9aQz.js',
        'line' => 1,
        'stack' => ['dist/assets/app-B1x_9aQz.js:1:2345 render()'],
        'fingerprint' => 'aaaa0001',
        'url' => 'https://site.test/about/',
        'count' => 1,
        'build' => 'abc12345',
        'browser' => 'Chrome 131',
        ...$fields,
    ];
}

describe('BrowserErrorStore', function () {
    beforeEach(function () {
        $this->directory = errorLogDirectory();
        $this->store = new BrowserErrorStore($this->directory);
        $this->now = strtotime('2026-12-07 10:00:00 UTC');
    });

    afterEach(fn() => removeErrorLogDirectory($this->directory));

    it('writes an issue and a sample, with the build id', function () {
        $this->store->record([browserStoreEntry()], $this->now);

        $issues = $this->store->issues();

        expect($issues)->toHaveCount(1);
        expect($issues[0])->toMatchArray([
            'fingerprint' => 'aaaa0001',
            'level' => 'error',
            'class' => 'TypeError',
            'message' => 'x is undefined',
            'first_seen' => '2026-12-07T10:00:00Z',
            'last_seen' => '2026-12-07T10:00:00Z',
            'count' => 1,
            'builds' => ['abc12345'],
            'urls' => ['https://site.test/about/' => 1],
            'browsers' => ['Chrome 131' => 1],
        ]);

        $samples = $this->store->samples()->entries();

        expect($samples)->toHaveCount(1);
        expect($samples[0])->toMatchArray([
            'time' => '2026-12-07T10:00:00Z',
            'fingerprint' => 'aaaa0001',
            'build' => 'abc12345',
            'file' => 'dist/assets/app-B1x_9aQz.js',
        ]);
    });

    it('counts one fingerprint posted many times, with at most 5 samples an hour', function () {
        for ($index = 0; $index < 12; $index++) {
            $this->store->record([browserStoreEntry(['count' => 2])], $this->now + $index);
        }

        expect($this->store->issues()[0]['count'])->toBe(24);
        expect($this->store->issues()[0]['last_seen'])->toBe('2026-12-07T10:00:11Z');
        expect($this->store->samples()->entries())->toHaveCount(5);

        $this->store->record([browserStoreEntry()], $this->now + 3600);

        expect($this->store->samples()->entries())->toHaveCount(6);
    });

    it('keeps the top 5 URLs and browsers, and the builds', function () {
        foreach (range(1, 7) as $index) {
            $this->store->record([browserStoreEntry([
                'url' => 'https://site.test/page-' . $index . '/',
                'count' => $index,
                'build' => 'build00' . ($index % 2),
            ])], $this->now);
        }

        $issue = $this->store->issues()[0];

        expect(array_keys($issue['urls']))->toBe([
            'https://site.test/page-7/',
            'https://site.test/page-6/',
            'https://site.test/page-5/',
            'https://site.test/page-4/',
            'https://site.test/page-3/',
        ]);
        expect($issue['builds'])->toBe(['build000', 'build001']);
    });

    it('removes the issue with the oldest last_seen beyond 200', function () {
        foreach (range(1, 200) as $index) {
            $this->store->record([browserStoreEntry(['fingerprint' => sprintf('f%07d', $index)])], $this->now + $index);
        }

        $this->store->record([browserStoreEntry(['fingerprint' => 'new00001'])], $this->now + 1000);

        $fingerprints = array_column($this->store->issues(), 'fingerprint');

        expect($fingerprints)->toHaveCount(200);
        expect($fingerprints)->toContain('new00001', 'f0000002', 'f0000200');
        expect($fingerprints)->not->toContain('f0000001');
    });

    it('removes the issues and the log files not written for 7 days', function () {
        $this->store->record([browserStoreEntry(['fingerprint' => 'old00001'])], $this->now);
        touch($this->store->samples()->file(), $this->now - 1);

        $later = $this->now + BrowserErrorStore::TTL + 60;
        $this->store->record([browserStoreEntry(['fingerprint' => 'new00001'])], $later);

        expect(array_column($this->store->issues(), 'fingerprint'))->toBe(['new00001']);
        expect(array_column($this->store->samples()->entries(), 'fingerprint'))->toBe(['new00001']);
    });

    it('sorts the issues by count', function () {
        $this->store->record([
            browserStoreEntry(['fingerprint' => 'rare0001', 'count' => 1]),
            browserStoreEntry(['fingerprint' => 'often001', 'count' => 9]),
        ], $this->now);

        expect(array_column($this->store->issues(), 'fingerprint'))->toBe(['often001', 'rare0001']);
    });

    it('clears the issues and the samples', function () {
        $this->store->record([browserStoreEntry()], $this->now);

        expect($this->store->clear())->toBe(2);
        expect($this->store->issues())->toBe([]);
        expect($this->store->samples()->entries())->toBe([]);
    });
});
