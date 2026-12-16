<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Memory;

use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Translate\PhpFile;

/**
 * The translations that a driver already gave, so the engine never translates a text twice.
 *
 * One PHP file for each language pair, `<directory>/memory-<from>-<to>.php`. It returns an array keyed
 * by `sha1(<format> NUL <source>)`. Each value is `[translation, driver, version, date]`. A write
 * takes a lock, merges with the file as it is then, and replaces the file atomically.
 */
final class TranslationMemory
{
    /**
     * The files read so far, by path.
     *
     * @var array<string, array<array-key, mixed>>
     */
    private array $loaded = [];

    public function __construct(
        private readonly string $directory,
    ) {}

    public static function key(Format $format, string $source): string
    {
        return sha1($format->value . "\0" . $source);
    }

    public function file(string $from, string $to): string
    {
        return rtrim($this->directory, '/') . '/memory-' . $from . '-' . $to . '.php';
    }

    /**
     * The translation of a text, or null when the memory has none.
     */
    public function get(string $from, string $to, Format $format, string $source): ?string
    {
        return $this->getMany($from, $to, $format, [$source])[$source] ?? null;
    }

    /**
     * The translations that the memory has, by source text.
     *
     * @param list<string> $sources
     *
     * @return array<string, string>
     */
    public function getMany(string $from, string $to, Format $format, array $sources): array
    {
        $entries = $this->entries($this->file($from, $to));
        $found = [];

        foreach ($sources as $source) {
            $entry = $entries[self::key($format, $source)] ?? null;

            if (is_array($entry) && is_string($entry[0] ?? null)) {
                $found[$source] = $entry[0];
            }
        }

        return $found;
    }

    public function put(
        string $from,
        string $to,
        Format $format,
        string $source,
        string $translation,
        string $driver,
        string $version,
    ): void {
        $this->putMany($from, $to, $format, [$source => $translation], $driver, $version);
    }

    /**
     * Keep translations.
     *
     * @param array<string, string> $translations The translation of each source text.
     */
    public function putMany(
        string $from,
        string $to,
        Format $format,
        array $translations,
        string $driver,
        string $version,
    ): void {
        if ($translations === []) {
            return;
        }

        $path = $this->file($from, $to);
        $date = gmdate('c');

        PhpFile::locked($path, function () use ($path, $format, $translations, $driver, $version, $date): void {
            // Read the file again under the lock: another process may have written since the last read.
            $entries = PhpFile::read($path);

            foreach ($translations as $source => $translation) {
                $entries[self::key($format, $source)] = [$translation, $driver, $version, $date];
            }

            PhpFile::write($path, $entries);
            $this->loaded[$path] = $entries;
        });
    }

    /**
     * @return array<array-key, mixed>
     */
    private function entries(string $path): array
    {
        return $this->loaded[$path] ??= PhpFile::read($path);
    }
}
