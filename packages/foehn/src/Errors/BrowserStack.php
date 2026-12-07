<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Errors;

/**
 * The frames of a browser stack that are the theme's own code: the files of its
 * `dist` URLs.
 */
final readonly class BrowserStack
{
    /** The own frames an entry keeps. */
    private const int FRAMES = 8;

    /**
     * @param string $distUri The public URI of the theme's build directory
     */
    public function __construct(
        private string $distUri,
    ) {}

    /**
     * The first own frame of a stack, with the own frames as `wp foehn errors` prints
     * them and the number of other frames, or null when no frame is the theme's.
     *
     * @return array{file: string, line: int, fn: string, stack: list<string>}|null
     */
    public function firstOwnFrame(string $stack): ?array
    {
        $own = [];
        $first = null;
        $others = 0;

        foreach (self::frames($stack) as $frame) {
            $file = $this->ownFile($frame['url']);

            if ($file === null || count($own) >= self::FRAMES) {
                $others++;
                continue;
            }

            $first ??= ['file' => $file, 'line' => $frame['line'], 'fn' => $frame['fn']];
            $own[] = sprintf(
                '%s:%d:%d%s',
                $file,
                $frame['line'],
                $frame['column'],
                $frame['fn'] === '' ? '' : ' ' . $frame['fn'] . '()',
            );
        }

        if ($first === null) {
            return null;
        }

        if ($others > 0) {
            $own[] = sprintf('+%d other %s', $others, $others === 1 ? 'frame' : 'frames');
        }

        return [...$first, 'stack' => $own];
    }

    /**
     * The file of a frame URL in the theme's `dist`, relative to the theme, or null.
     *
     * The scheme is ignored: behind a TLS proxy, WordPress may build `http` theme URLs
     * for a page the browser loaded over `https`.
     */
    private function ownFile(string $url): ?string
    {
        $dist = preg_replace('~^https?:~', '', $this->distUri) ?? $this->distUri;
        $url = preg_replace(['~^https?:~', '~[?#].*$~'], '', $url) ?? $url;

        if (!str_starts_with($url, $dist) || $url === $dist || str_contains($url, '..')) {
            return null;
        }

        return 'dist/' . substr($url, strlen($dist));
    }

    /**
     * The frames of a stack, as Chromium (`at fn (url:line:column)`) and Firefox or
     * Safari (`fn@url:line:column`) write them, as the Vite plugin reads them. Other
     * lines, such as the message, are skipped.
     *
     * @return list<array{fn: string, url: string, line: int, column: int}>
     */
    private static function frames(string $stack): array
    {
        $frames = [];

        foreach (explode("\n", $stack) as $text) {
            if (
                preg_match('/^\s*at\s+(?:(.*?)\s+\()?(.+?):(\d+):(\d+)\)?\s*$/', $text, $match) !== 1
                && preg_match('/^\s*(.*?)@(.+?):(\d+):(\d+)\s*$/', $text, $match) !== 1
            ) {
                continue;
            }

            $frames[] = [
                'fn' => preg_match('/^[\w$.<>\[\] ]{1,100}$/', $match[1]) === 1 ? $match[1] : '',
                'url' => $match[2],
                'line' => (int) $match[3],
                'column' => (int) $match[4],
            ];
        }

        return $frames;
    }
}
