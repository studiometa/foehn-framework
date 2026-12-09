<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Errors;

use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeZone;
use Studiometa\Foehn\Trace\TraceStore;

/**
 * The options of `wp foehn errors`, checked: which log, which entries, how many, in
 * which format.
 */
final readonly class ErrorsQuery
{
    /** @var list<string> */
    private const array FORMATS = ['text', 'json'];

    /** @var list<string> */
    private const array BROWSER_LEVELS = [...BrowserEntries::LEVELS, 'console'];

    /**
     * @param list<string> $levels
     */
    private function __construct(
        public bool $browser,
        public bool $group,
        public string $format,
        public int $limit,
        public array $levels,
        public ?string $from,
        public ?string $request,
        public ?string $fingerprint,
    ) {}

    /**
     * Whether the options ask for the browser logs: --browser, --group or --fingerprint.
     *
     * @param array<string, mixed> $options
     */
    public static function wantsBrowser(array $options): bool
    {
        return (
            ($options['browser'] ?? null) !== null
            || ($options['group'] ?? null) !== null
            || ($options['fingerprint'] ?? null) !== null
        );
    }

    /**
     * The query of the options, or the message of the first option that is not valid.
     *
     * @param array<string, mixed> $options
     */
    public static function fromOptions(array $options): self|string
    {
        $browser = self::wantsBrowser($options);
        $group = ($options['group'] ?? null) !== null;
        $format = $options['format'] ?? 'text';
        $limit = $options['limit'] ?? ($group ? '20' : '1');
        $request = $options['request'] ?? null;
        $fingerprint = $options['fingerprint'] ?? null;
        $levels = self::levels($options['level'] ?? null);
        $known = $browser ? self::BROWSER_LEVELS : EntryBuilder::LEVELS;
        $unknown = array_diff($levels, $known);
        $from = self::since($options['since'] ?? null);

        $error = match (true) {
            !is_string($format) || !in_array($format, self::FORMATS, true) => 'Unknown format. Use text or json.',
            !is_string($limit) || !ctype_digit($limit) || (int) $limit < 1 => '--limit must be a number of 1 or more.',
            $browser && $request !== null
                => '--request does not apply to --browser: browser entries have no request id.',
            $request !== null && (!is_string($request) || preg_match(TraceStore::ID_PATTERN, $request) !== 1)
                => '--request must be the id of a traced request: 6 characters such as 3fa2c1.',
            $fingerprint !== null && (!is_string($fingerprint) || preg_match('/^[0-9a-f]{8}$/', $fingerprint) !== 1)
                => '--fingerprint must be the id of a browser issue: 8 characters such as 3fa2c1b4.',
            $unknown !== [] => sprintf("Unknown level '%s'. Use %s.", implode("', '", $unknown), implode(', ', $known)),
            $from === false => sprintf("'%s' is not a date.", (string) $options['since']),
            default => null,
        };

        if ($error !== null || $from === false) {
            return $error ?? '';
        }

        return new self($browser, $group, $format, (int) $limit, $levels, $from, $request, $fingerprint);
    }

    /**
     * Whether an entry, or an issue with `last_seen` as its time, matches the query.
     *
     * @param array<string, mixed> $entry
     */
    public function matches(array $entry, string $time = 'time'): bool
    {
        return (
            ($this->levels === [] || in_array($entry['level'] ?? null, $this->levels, true))
            && ($this->from === null || is_string($entry[$time] ?? null) && $entry[$time] >= $this->from)
            && ($this->request === null || EntryText::field($entry, 'http.request.id') === $this->request)
            && ($this->fingerprint === null || ($entry['fingerprint'] ?? null) === $this->fingerprint)
        );
    }

    /**
     * @return list<string>
     */
    private static function levels(mixed $levels): array
    {
        return is_string($levels) ? array_values(array_filter(array_map(trim(...), explode(',', $levels)))) : [];
    }

    /**
     * The UTC time of --since, null without it, or false when it is not a date.
     */
    private static function since(mixed $since): string|false|null
    {
        if (!is_string($since)) {
            return null;
        }

        try {
            return new DateTimeImmutable($since, new DateTimeZone('UTC'))
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s\Z');
        } catch (DateMalformedStringException) {
            return false;
        }
    }
}
