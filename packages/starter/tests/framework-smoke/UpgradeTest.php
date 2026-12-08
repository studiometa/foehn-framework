<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * `wp foehn upgrade`, against a real WordPress.
 *
 * The unit suite proves the parser on excerpts of CHANGELOG.md. What only the starter
 * shows is that the command is registered and finds the CHANGELOG.md that the
 * installed studiometa/foehn carries in vendor/. CI copies the root CHANGELOG.md into
 * the packages before it installs them, as the split does for their mirrors.
 */

/**
 * Run the command and decode the JSON line it printed.
 *
 * Site::run() merges stderr, where this image prints PHP deprecations, so the JSON is
 * the last line that starts with `[`.
 *
 * @return array{status: int, output: string, entries: mixed}
 */
function upgradeOnSite(string $options): array
{
    $result = Site::run('wp foehn upgrade --format=json ' . $options);
    $lines = array_values(array_filter(
        explode("\n", $result['output']),
        static fn(string $line): bool => str_starts_with($line, '['),
    ));

    return [
        'status' => $result['status'],
        'output' => $result['output'],
        'entries' => $lines === [] ? null : json_decode((string) end($lines), true),
    ];
}

beforeEach(
    fn() => Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.'),
);

it('prints the changelog entries after an old version, from the installed framework', function () {
    $result = upgradeOnSite('--from=0.12.3');

    expect($result['status'])->toBe(0, $result['output']);
    expect($result['entries'])->toBeArray($result['output'])->not->toBeEmpty();

    foreach ($result['entries'] as $entry) {
        expect(array_keys($entry))->toBe(['version', 'section', 'breaking', 'text']);
        expect(version_compare($entry['version'], '0.12.3', '>'))->toBeTrue($entry['version']);
    }

    $defer = array_values(array_filter(
        $result['entries'],
        static fn(array $entry): bool => $entry['version'] === '0.13.0' && str_contains($entry['text'], 'Defer'),
    ));

    expect($defer)->toHaveCount(1);
    expect($defer[0]['breaking'])->toBeTrue();
    expect($defer[0]['section'])->toBe('Changed');
});

it('prints only the breaking entries with --breaking', function () {
    $result = upgradeOnSite('--from=0.12.3 --breaking');

    expect($result['status'])->toBe(0, $result['output']);
    expect($result['entries'])->toBeArray($result['output'])->not->toBeEmpty();
    expect(array_unique(array_column($result['entries'], 'breaking')))->toBe([true]);
});

it('refuses a --from that is not a version', function () {
    $result = Site::run('wp foehn upgrade --from=latest');

    expect($result['status'])->not->toBe(0);
    expect($result['output'])->toContain('--from must be a version');
});
