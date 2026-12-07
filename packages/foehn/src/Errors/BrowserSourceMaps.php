<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Errors;

use Spatie\SourcemapsLookup\Exceptions\InvalidSourceMap;
use Spatie\SourcemapsLookup\SourceMapLookup;
use Studiometa\Foehn\Assets\ViteManifest;

/**
 * The frames of a browser sample, mapped to the theme's source files through the
 * source maps of the build.
 *
 * `@studiometa/foehn-vite-plugin` writes a `.map` beside each built file. A frame
 * such as `dist/assets/app-B1x_9aQz.js:1:2345` becomes `assets/js/app.js:12:5`, a
 * path relative to the theme. The maps on the disk are those of the current build
 * only, so a sample of an earlier build keeps its frames: its build id says which
 * build they belong to.
 *
 * The mapping runs when the log is read, not when a report is written: a report is
 * untrusted, and reading a map for each one would cost every request.
 */
final class BrowserSourceMaps
{
    /** How `frames` says that the stack was mapped. */
    public const string MAPPED = 'mapped';

    /** How `frames` says that the sample is of an earlier build. */
    public const string EARLIER_BUILD = 'not mapped: earlier build';

    /** How `frames` says that the current build has no map for the frames. */
    public const string NO_MAP = 'not mapped: no source map';

    /** @var array<string, SourceMapLookup|null> The maps read, by built file */
    private array $maps = [];

    /**
     * @param string $themeDirectory The theme directory, which the `dist/…` files of the frames are relative to
     * @param string|null $currentBuild The build id of the files in `dist`, null when there is no build
     */
    public function __construct(
        private readonly string $themeDirectory,
        private readonly ?string $currentBuild,
    ) {}

    /**
     * The maps of the active (parent) theme, where the collector finds the theme's
     * `dist` URLs.
     */
    public static function forTheme(): self
    {
        return new self(get_template_directory(), ViteManifest::fromTheme()->buildId());
    }

    /**
     * A sample of the browser error collector with its stack, file and line mapped to
     * the source when it is of the current build, and a `frames` field that says
     * whether they were. An entry without a build id or a stack, such as an entry of
     * the Vite dev server or a failed resource, is returned as it is.
     *
     * @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    public function map(array $entry): array
    {
        $build = $entry['build'] ?? null;
        $stack = is_array($entry['stack'] ?? null) ? array_values($entry['stack']) : [];

        if (!is_string($build) || $stack === []) {
            return $entry;
        }

        if ($build !== $this->currentBuild) {
            return [...$entry, 'frames' => self::EARLIER_BUILD];
        }

        $mapped = array_map(fn(mixed $frame): ?array => is_string($frame) ? $this->frame($frame) : null, $stack);

        if (array_filter($mapped) === []) {
            return [...$entry, 'frames' => self::NO_MAP];
        }

        $first = $mapped[0];

        return [
            ...$entry,
            'file' => $first === null ? $entry['file'] ?? null : $first['file'],
            'line' => $first === null ? $entry['line'] ?? null : $first['line'],
            'stack' => array_map(
                static fn(mixed $frame, ?array $source): mixed => $source === null ? $frame : $source['text'],
                $stack,
                $mapped,
            ),
            'frames' => self::MAPPED,
        ];
    }

    /**
     * One frame as the collector stores it, `dist/<file>:<line>:<column> <fn>()`,
     * mapped to the source, or null when it is not a frame of `dist` or the map has no
     * source for it.
     *
     * @return array{file: string, line: int, text: string}|null
     */
    private function frame(string $frame): ?array
    {
        $match = [];

        if (preg_match('~^(dist/[\w@+./-]+\.[cm]?js):(\d+):(\d+)(?: ([\w$.<>\[\] ]+)\(\))?$~', $frame, $match) !== 1) {
            return null;
        }

        $map = str_contains($match[1], '..') ? null : $this->lookup($match[1]);

        if ($map === null) {
            return null;
        }

        $line = (int) $match[2];
        // A browser column starts at 1, a source map column at 0.
        $column = max(0, (int) $match[3] - 1);

        try {
            $position = $map->lookup($line, $column);
            $scope = $position === null ? null : $map->scopeAt($line, $column);
        } catch (InvalidSourceMap) {
            return null;
        }

        if ($position === null || $position->sourceFileName === null) {
            return null;
        }

        $file = self::source(dirname($match[1]), $position->sourceFileName);
        $function = $scope->name ?? $match[4] ?? '';

        return [
            'file' => $file,
            'line' => $position->sourceLine,
            'text' => sprintf(
                '%s:%d:%d%s',
                $file,
                $position->sourceLine,
                $position->sourceColumn + 1,
                $function === '' ? '' : ' ' . $function . '()',
            ),
        ];
    }

    /**
     * The map of a built file, read once.
     */
    private function lookup(string $file): ?SourceMapLookup
    {
        if (!array_key_exists($file, $this->maps)) {
            $path = rtrim($this->themeDirectory, '/') . '/' . $file . '.map';

            try {
                $this->maps[$file] = is_file($path) ? SourceMapLookup::fromFile($path) : null;
            } catch (InvalidSourceMap) {
                $this->maps[$file] = null;
            }
        }

        return $this->maps[$file];
    }

    /**
     * A source of a map, relative to the theme. Vite writes the sources relative to
     * the map. A source with a scheme, or an absolute path, stays as it is.
     */
    private static function source(string $directory, string $source): string
    {
        if (str_starts_with($source, '/') || preg_match('~^[a-z][a-z\d+.-]*:~i', $source) === 1) {
            return $source;
        }

        $parts = [];

        foreach (explode('/', $directory . '/' . $source) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }

            if ($part === '..' && $parts !== [] && end($parts) !== '..') {
                array_pop($parts);
                continue;
            }

            $parts[] = $part;
        }

        return implode('/', $parts);
    }
}
