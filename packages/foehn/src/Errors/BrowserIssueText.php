<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Errors;

/**
 * A browser issue as `wp foehn errors --group` prints it: what failed, how often,
 * since when, where, and in which builds.
 *
 * Every value goes through EntryText::clean(): a visitor wrote it.
 */
final class BrowserIssueText
{
    /**
     * Whether an issue was seen only in builds before the current one.
     *
     * @param array<string, mixed> $issue
     */
    public static function onlyInEarlierBuilds(array $issue, ?string $currentBuild): bool
    {
        $builds = is_array($issue['builds'] ?? null) ? $issue['builds'] : [];

        return $currentBuild !== null && $builds !== [] && !in_array($currentBuild, $builds, true);
    }

    /**
     * The issues shown, then how to read more, and that the entries are untrusted.
     * An empty line separates two issues.
     *
     * @param list<array<string, mixed>> $shown
     * @param int $total The number of issues, shown or not
     * @return list<string>
     */
    public static function report(array $shown, int $total, ?string $currentBuild): array
    {
        $lines = [];

        foreach ($shown as $issue) {
            $lines = [...$lines, ...self::lines($issue, $currentBuild), ''];
        }

        if ($total > count($shown)) {
            $lines[] = sprintf(
                '%d more: wp foehn errors --browser --group --limit=%d.',
                $total - count($shown),
                $total,
            );
        }

        $lines[] = 'Samples of one issue: wp foehn errors --browser --fingerprint=<id>. Every field: --format=json.';
        $lines[] = ErrorsCommand::UNTRUSTED;

        return $lines;
    }

    /**
     * One issue, in a few lines.
     *
     * @param array<string, mixed> $issue
     * @return list<string>
     */
    public static function lines(array $issue, ?string $currentBuild): array
    {
        $builds = array_map(
            EntryText::clean(...),
            array_filter(is_array($issue['builds'] ?? null) ? $issue['builds'] : [], is_string(...)),
        );
        $lines = [
            sprintf(
                '%s  %d×  %s  %s: %s',
                EntryText::text($issue['fingerprint'] ?? null),
                is_int($issue['count'] ?? null) ? $issue['count'] : 0,
                EntryText::text($issue['level'] ?? null),
                EntryText::text($issue['class'] ?? null),
                EntryText::cut(EntryText::text($issue['message'] ?? null)),
            ),
            sprintf(
                '  first seen %s · last seen %s%s%s',
                self::time($issue['first_seen'] ?? null),
                self::time($issue['last_seen'] ?? null),
                $builds === [] ? '' : ' · builds ' . implode(', ', $builds),
                self::onlyInEarlierBuilds($issue, $currentBuild) ? ' (only earlier builds)' : '',
            ),
        ];

        $file = EntryText::text($issue['file'] ?? null);

        if ($file !== '') {
            $lines[] = sprintf('  in %s:%d', $file, is_int($issue['line'] ?? null) ? $issue['line'] : 0);
        }

        foreach (['urls', 'browsers'] as $key) {
            $counts = self::counts($issue[$key] ?? null);

            if ($counts !== '') {
                $lines[] = '  ' . $counts;
            }
        }

        return $lines;
    }

    private static function time(mixed $value): string
    {
        return str_replace(['T', 'Z'], [' ', ' UTC'], EntryText::text($value));
    }

    /**
     * `value (count)`, separated by commas.
     */
    private static function counts(mixed $counts): string
    {
        if (!is_array($counts)) {
            return '';
        }

        $parts = [];

        foreach ($counts as $value => $count) {
            $parts[] = sprintf('%s (%d)', EntryText::clean((string) $value), is_int($count) ? $count : 0);
        }

        return implode(', ', $parts);
    }
}
