<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Errors;

/**
 * An error entry as `wp foehn errors` prints it: what failed, where, on which request.
 */
final class EntryText
{
    /** The stack frames the text shows. JSON has all of them. */
    private const int FRAMES = 5;

    /** The characters of a message the text shows. JSON has the whole message. */
    private const int MESSAGE = 300;

    /**
     * One entry, in a few lines: what failed, where, on which request.
     *
     * @param array<string, mixed> $entry
     * @return list<string>
     */
    public static function lines(array $entry): array
    {
        $lines = [sprintf(
            '%s: %s',
            self::text($entry['class'] ?? null),
            self::cut(self::text($entry['message'] ?? null)),
        )];
        $where = self::text($entry['file'] ?? null);
        $lines[] = sprintf(
            '  %s%s at %s%s',
            self::text($entry['level'] ?? null),
            ($entry['handled'] ?? false) === true
                ? sprintf(', handled (%s)', self::text($entry['source'] ?? null))
                : '',
            str_replace(['T', 'Z'], [' ', ' UTC'], self::text($entry['time'] ?? null)),
            $where === '' ? '' : sprintf(' in %s:%d', $where, is_int($entry['line'] ?? null) ? $entry['line'] : 0),
        );

        if (is_string($entry['twig'] ?? null)) {
            $lines[] = '  twig ' . self::clean($entry['twig']);
        }

        foreach (self::strings($entry['previous'] ?? null) as $previous) {
            $lines[] = '  caused by ' . self::cut($previous);
        }

        $request = array_filter([
            trim(self::text($entry['method'] ?? null) . ' ' . self::text($entry['url'] ?? null)),
            self::labelled('template', $entry['template'] ?? null),
            self::labelled('controller', $entry['controller'] ?? null),
            self::labelled('view', $entry['view'] ?? null),
            self::text($entry['browser'] ?? null),
            self::labelled('build', $entry['build'] ?? null),
            self::labelled('frames', $entry['frames'] ?? null),
            self::labelled('fingerprint', $entry['fingerprint'] ?? null),
        ]);

        if ($request !== []) {
            $lines[] = '  ' . implode(' · ', $request);
        }

        $context = self::strings($entry['context'] ?? null);

        if ($context !== []) {
            $lines[] = '  context ' . implode(', ', $context);
        }

        $stack = self::strings($entry['stack'] ?? null);

        if (count($stack) > self::FRAMES) {
            $stack = [...array_slice($stack, 0, self::FRAMES - 1), '…'];
        }

        foreach ($stack as $frame) {
            $lines[] = '    ' . $frame;
        }

        return $lines;
    }

    /**
     * A text without ANSI escape sequences and control characters, so a value that a
     * visitor wrote cannot move the cursor, clear the screen or change the colors of
     * the terminal that prints it. A line break becomes a space.
     */
    public static function clean(string $text): string
    {
        $text = preg_replace('/\e(?:\[[0-?]*[ -\/]*[@-~]|\][^\a\e]*(?:\a|\e\\\\)?|[@-Z\\\\-_])/', '', $text) ?? '';

        return preg_replace('/[\x00-\x1F\x7F]|\xC2[\x80-\x9F]/', ' ', $text) ?? '';
    }

    public static function cut(string $text): string
    {
        return mb_strlen($text) > self::MESSAGE ? mb_substr($text, 0, self::MESSAGE) . '…' : $text;
    }

    private static function labelled(string $label, mixed $value): string
    {
        return is_string($value) && $value !== '' ? $label . ' ' . self::clean($value) : '';
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_map(self::clean(...), array_filter($value, is_string(...)))) : [];
    }

    public static function text(mixed $value): string
    {
        return is_scalar($value) ? self::clean((string) $value) : '';
    }
}
