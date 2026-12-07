<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Errors;

/**
 * The entries of one report of the browser error collector that the site keeps.
 *
 * Anyone can post a report, so nothing in it is trusted:
 *
 * - the page URL must be on a host of the site, and loses its query string and fragment;
 * - an error or a rejection is kept only when its stack has a frame in the theme's
 *   `dist` URLs. A `throw` typed in the console (`<anonymous>`) and the errors of a
 *   browser extension (`chrome-extension://`) have none;
 * - a failed resource is kept only when its URL is on a host of the site;
 * - every text is cut, and an entry keeps no IP address.
 *
 * Each entry gets a fingerprint: its type, its normalized message and its first own
 * frame. The frame is the file without the content hash Vite adds to its name, and the
 * function, without the line and column: those of a minified bundle change with each
 * build, and the same error would become a new issue on each deployment.
 */
final class BrowserEntries
{
    /** The entries one report can hold, as the collector sends them. */
    public const int MAX_ENTRIES = 20;

    /** The levels of the collector's entries. */
    public const array LEVELS = ['error', 'rejection', 'resource', 'csp'];

    private const int MESSAGE = 1000;

    /**
     * @param list<string> $hosts The hosts of the site, lowercase: one for each domain of a
     *                            multilingual site with one domain per language
     * @param string $distUri The public URI of the theme's build directory
     */
    public function __construct(
        private readonly array $hosts,
        private readonly string $distUri,
    ) {}

    /**
     * The entries of a report to keep, with their fingerprint.
     *
     * @param array<array-key, mixed> $payload The decoded report
     * @param string $userAgent The `User-Agent` header of the report
     * @return list<array<string, mixed>>
     */
    public function fromPayload(array $payload, string $userAgent): array
    {
        $url = $this->sameHost($payload['url'] ?? null);
        $list = $payload['entries'] ?? null;

        if ($url === null || !is_array($list)) {
            return [];
        }

        $build = $payload['build'] ?? null;
        $build = is_string($build) && preg_match('/^[0-9a-f]{1,32}$/', $build) === 1 ? $build : null;
        $browser = self::browser($userAgent);
        $entries = [];

        foreach (array_slice($list, 0, self::MAX_ENTRIES) as $raw) {
            $entry = is_array($raw) ? $this->entry($raw) : null;

            if ($entry === null) {
                continue;
            }

            $entries[] = [
                ...$entry,
                'url' => $url,
                'count' => max(1, min(10_000, self::int($raw['count'] ?? 1))),
                'build' => $build,
                'browser' => $browser,
            ];
        }

        return $entries;
    }

    /**
     * A short name of the browser: its name and major version.
     */
    public static function browser(string $userAgent): string
    {
        $names = ['Edg/' => 'Edge', 'OPR/' => 'Opera', 'Firefox/' => 'Firefox', 'Chrome/' => 'Chrome'];

        foreach ($names as $token => $name) {
            if (preg_match('~' . preg_quote($token, '~') . '(\d+)~', $userAgent, $match) === 1) {
                return $name . ' ' . $match[1];
            }
        }

        if (preg_match('~Version/(\d+)[^ ]* (?:Mobile/\S+ )?Safari/~', $userAgent, $match) === 1) {
            return 'Safari ' . $match[1];
        }

        return 'Other';
    }

    /**
     * @param array<array-key, mixed> $raw
     * @return array<string, mixed>|null
     */
    private function entry(array $raw): ?array
    {
        $type = $raw['type'] ?? null;
        $name = self::text($raw['name'] ?? null, 200);

        return match ($type) {
            'error', 'rejection' => $this->error($type, $name, $raw),
            'resource' => $this->resource($name, $raw),
            'csp' => $this->violation($name, $raw),
            default => null,
        };
    }

    /**
     * @param array<array-key, mixed> $raw
     * @return array<string, mixed>|null
     */
    private function error(string $type, string $name, array $raw): ?array
    {
        $first = new BrowserStack($this->distUri)->firstOwnFrame(self::text($raw['stack'] ?? null, 8000));

        if ($first === null) {
            return null;
        }

        $class = $name === '' ? 'Error' : $name;
        $message = self::text($raw['message'] ?? null, self::MESSAGE);
        $unhashed = preg_replace('/-[\w-]{8}(?=\.[a-z]+$)/', '', $first['file']) ?? $first['file'];

        return [
            'level' => $type,
            'class' => $class,
            'message' => $message,
            'file' => $first['file'],
            'line' => $first['line'],
            'stack' => $first['stack'],
            'fingerprint' => self::fingerprint(
                $type,
                $class,
                self::normalize($message),
                $unhashed . ' ' . $first['fn'],
            ),
        ];
    }

    /**
     * @param array<array-key, mixed> $raw
     * @return array<string, mixed>|null
     */
    private function resource(string $name, array $raw): ?array
    {
        $source = $this->sameHost($raw['source'] ?? null);

        if ($source === null) {
            return null;
        }

        $class = preg_match('/^[a-z]{1,20}$/', $name) === 1 ? $name : 'resource';
        $status = self::text($raw['message'] ?? null, 20);
        $status = preg_match('/^(Failed|HTTP \d{3})$/', $status) === 1 ? $status : 'Failed';

        return [
            'level' => 'resource',
            'class' => $class,
            'message' => $status . ' ' . $source,
            'file' => null,
            'line' => null,
            'stack' => [],
            'source' => $source,
            'fingerprint' => self::fingerprint('resource', $class, $status, $source),
        ];
    }

    /**
     * A CSP violation. The page URL is on a host of the site; the blocked URI may be on
     * another one, which is what the policy blocked, so it keeps its origin only.
     *
     * @param array<array-key, mixed> $raw
     * @return array<string, mixed>|null
     */
    private function violation(string $directive, array $raw): ?array
    {
        if (preg_match('/^[a-z-]{1,40}$/', $directive) !== 1) {
            return null;
        }

        $blocked = self::text($raw['message'] ?? null, 2000);
        $parts = parse_url($blocked);
        $scheme = is_array($parts) ? $parts['scheme'] ?? null : null;
        $host = is_array($parts) ? $parts['host'] ?? null : null;
        $port = is_array($parts) ? $parts['port'] ?? null : null;

        // An origin, or one of the keywords browsers send: `inline`, `eval`, `data`, `blob`.
        $blocked = match (true) {
            $scheme !== null && $host !== null => $scheme . '://' . $host . ($port === null ? '' : ':' . $port),
            preg_match('/^[a-z-]{1,20}$/', $blocked) === 1 => $blocked,
            default => 'other',
        };

        return [
            'level' => 'csp',
            'class' => $directive,
            'message' => 'Blocked ' . $blocked,
            'file' => null,
            'line' => null,
            'stack' => [],
            'fingerprint' => self::fingerprint('csp', $directive, $blocked, ''),
        ];
    }

    /**
     * A URL on a host of the site, without its query string and fragment, or null.
     */
    private function sameHost(mixed $url): ?string
    {
        if (!is_string($url) || strlen($url) > 2000) {
            return null;
        }

        $parts = parse_url($url);

        if (
            !is_array($parts)
            || !in_array($parts['scheme'] ?? null, ['http', 'https'], true)
            || !in_array(strtolower($parts['host'] ?? ''), $this->hosts, true)
        ) {
            return null;
        }

        return sprintf(
            '%s://%s%s%s',
            $parts['scheme'],
            strtolower((string) $parts['host']),
            ($parts['port'] ?? null) === null ? '' : ':' . $parts['port'],
            $parts['path'] ?? '/',
        );
    }

    /**
     * The message with what changes between two occurrences of one error removed:
     * numbers, and the whitespace.
     */
    private static function normalize(string $message): string
    {
        return trim(preg_replace(['/\d+/', '/\s+/'], ['0', ' '], $message) ?? $message);
    }

    private static function fingerprint(string ...$parts): string
    {
        return substr(hash('xxh128', implode("\n", $parts)), 0, 8);
    }

    private static function text(mixed $value, int $length): string
    {
        return is_string($value) ? mb_substr($value, 0, $length) : '';
    }

    private static function int(mixed $value): int
    {
        return is_int($value) ? $value : 1;
    }
}
