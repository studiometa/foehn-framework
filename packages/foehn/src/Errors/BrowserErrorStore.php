<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Errors;

/**
 * What the browser error collector reported, in `wp-content/cache/foehn/errors`,
 * beside the PHP error log.
 *
 * - `browser-issues.json` has one issue per fingerprint: the first entry's fields,
 *   `first_seen`, `last_seen`, `count`, the build ids, and the top 5 URLs and
 *   browsers. At most `MAX_ISSUES`: the issue with the oldest `last_seen` goes first.
 *   It is read and written once per report, under `flock`.
 * - `browser-errors.jsonl` has full entries as samples: at most `SAMPLES_PER_HOUR`
 *   for each fingerprint in an hour, with the cap of `ErrorLog`.
 *
 * An issue not seen for `TTL` seconds is removed, and a log file older than that is
 * deleted, when a report is written.
 */
final readonly class BrowserErrorStore
{
    public const int MAX_ISSUES = 200;

    public const int SAMPLES_PER_HOUR = 5;

    public const int TTL = 7 * 86_400;

    private const int TOP = 5;

    private const int BUILDS = 10;

    private const string TIME = 'Y-m-d\TH:i:s\Z';

    public function __construct(
        private string $directory,
    ) {}

    /**
     * The store in `wp-content/cache/foehn/errors`, beside the PHP error log.
     */
    public static function inContentDirectory(): self
    {
        return new self(ErrorLog::inContentDirectory()->directory());
    }

    /**
     * The samples, as a log `wp foehn errors --browser` reads.
     */
    public function samples(): ErrorLog
    {
        return new ErrorLog($this->directory, ErrorLog::BROWSER);
    }

    public function issuesFile(): string
    {
        return rtrim($this->directory, '/') . '/browser-issues.json';
    }

    /**
     * Add the entries of one report.
     *
     * @param list<array<string, mixed>> $entries Entries as BrowserEntries gives them
     * @param int $now A Unix time
     */
    public function record(array $entries, int $now): void
    {
        if ($entries === []) {
            return;
        }

        if (!is_dir($this->directory) && !mkdir($this->directory, 0o775, true) && !is_dir($this->directory)) {
            return;
        }

        $handle = fopen($this->issuesFile(), 'c+');

        if ($handle === false) {
            return;
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                return;
            }

            $issues = $this->expire(self::decode((string) stream_get_contents($handle)), $now);
            $samples = $this->samples();
            $samples->prune($now - self::TTL);

            foreach ($entries as $entry) {
                $issues = $this->add($issues, $entry, $now, $samples);
            }

            $issues = self::cap($issues);

            ftruncate($handle, 0);
            rewind($handle);
            fwrite(
                $handle,
                (string) json_encode(
                    $issues,
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
                ),
            );
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Every issue, the most frequent first.
     *
     * @return list<array<string, mixed>>
     */
    public function issues(): array
    {
        $file = $this->issuesFile();
        $issues = is_file($file) ? array_values(self::decode((string) file_get_contents($file))) : [];

        usort(
            $issues,
            static fn(array $a, array $b): int => self::int($b['count'] ?? 0) <=> self::int($a['count'] ?? 0),
        );

        return $issues;
    }

    /**
     * Delete the issues and the samples.
     *
     * @return int The number of files deleted
     */
    public function clear(): int
    {
        $deleted = $this->samples()->clear();

        if (is_file($this->issuesFile()) && unlink($this->issuesFile())) {
            $deleted++;
        }

        return $deleted;
    }

    /**
     * @param array<string, array<string, mixed>> $issues
     * @param array<string, mixed> $entry
     * @return array<string, array<string, mixed>>
     */
    private function add(array $issues, array $entry, int $now, ErrorLog $samples): array
    {
        $fingerprint = $entry['fingerprint'] ?? null;

        if (!is_string($fingerprint)) {
            return $issues;
        }

        $time = gmdate(self::TIME, $now);
        $hour = gmdate('Y-m-d\TH', $now);
        $count = self::int($entry['count'] ?? 1);
        $issue = $issues[$fingerprint] ?? [
            'fingerprint' => $fingerprint,
            'level' => $entry['level'] ?? null,
            'class' => $entry['class'] ?? null,
            'message' => $entry['message'] ?? null,
            'file' => $entry['file'] ?? null,
            'line' => $entry['line'] ?? null,
            'first_seen' => $time,
            'last_seen' => $time,
            'count' => 0,
            'builds' => [],
            'urls' => [],
            'browsers' => [],
            'sample_hour' => $hour,
            'samples' => 0,
        ];

        $issue['last_seen'] = $time;
        $issue['count'] = self::int($issue['count']) + $count;
        $issue['urls'] = self::top($issue['urls'], $entry['url'] ?? null, $count);
        $issue['browsers'] = self::top($issue['browsers'], $entry['browser'] ?? null, $count);

        $build = $entry['build'] ?? null;

        if (is_string($build)) {
            $builds = array_values(array_diff(self::strings($issue['builds']), [$build]));
            $issue['builds'] = array_slice([...$builds, $build], -self::BUILDS);
        }

        if ($issue['sample_hour'] !== $hour) {
            $issue['sample_hour'] = $hour;
            $issue['samples'] = 0;
        }

        if (self::int($issue['samples']) < self::SAMPLES_PER_HOUR) {
            $issue['samples'] = self::int($issue['samples']) + 1;
            $samples->append(['time' => $time, ...$entry]);
        }

        $issues[$fingerprint] = $issue;

        return $issues;
    }

    /**
     * The issues seen in the last `TTL` seconds.
     *
     * @param array<string, array<string, mixed>> $issues
     * @return array<string, array<string, mixed>>
     */
    private function expire(array $issues, int $now): array
    {
        $oldest = gmdate(self::TIME, $now - self::TTL);

        return array_filter(
            $issues,
            static fn(array $issue): bool => is_string($issue['last_seen'] ?? null) && $issue['last_seen'] >= $oldest,
        );
    }

    /**
     * At most `MAX_ISSUES` issues: those with the oldest `last_seen` go first.
     *
     * @param array<string, array<string, mixed>> $issues
     * @return array<string, array<string, mixed>>
     */
    private static function cap(array $issues): array
    {
        if (count($issues) <= self::MAX_ISSUES) {
            return $issues;
        }

        uasort($issues, static fn(array $a, array $b): int => (string) $b['last_seen'] <=> (string) $a['last_seen']);

        return array_slice($issues, 0, self::MAX_ISSUES, true);
    }

    /**
     * Add to the count of one value, and keep the `TOP` values with the highest count.
     *
     * @return array<string, int>
     */
    private static function top(mixed $counts, mixed $value, int $count): array
    {
        /** @var array<string, int> $counts */
        $counts = is_array($counts) ? array_filter($counts, is_int(...)) : [];

        if (!is_string($value) || $value === '') {
            return $counts;
        }

        $counts[$value] = ($counts[$value] ?? 0) + $count;
        arsort($counts);

        return array_slice($counts, 0, self::TOP, true);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function decode(string $json): array
    {
        $decoded = $json === '' ? null : json_decode($json, true);

        if (!is_array($decoded)) {
            return [];
        }

        /** @var array<string, array<string, mixed>> */
        return array_filter(
            $decoded,
            static fn(mixed $issue, mixed $key): bool => is_string($key) && is_array($issue),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }

    private static function int(mixed $value): int
    {
        return is_int($value) ? $value : 0;
    }
}
