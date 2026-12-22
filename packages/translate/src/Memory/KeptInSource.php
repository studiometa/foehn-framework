<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Memory;

use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Translate\PhpFile;

/**
 * The texts that stay in the source language, because the translation of the engine failed the checks: it lost a
 * placeholder, or it changed the HTML tags. An editor reads the list ({@see self::pending()}) and writes the
 * translation by hand.
 *
 * One PHP file for each language pair, `<directory>/kept-<from>-<to>.php`. It returns an array keyed by
 * `sha1(<format> NUL <source>)`. Each value is `[format, source, translation of the engine, reason]`. A text
 * is no longer in the list when the {@see TranslationMemory} has a translation of it: the editor wrote one, or a later
 * run got a valid one.
 */
final readonly class KeptInSource
{
    public function __construct(
        private string $directory,
    ) {}

    public function file(string $from, string $to): string
    {
        return rtrim($this->directory, '/') . '/kept-' . $from . '-' . $to . '.php';
    }

    /**
     * Keep the rejected texts of a run.
     *
     * @param list<array{source: string, translation: string, reason: string}> $rejections
     */
    public function record(string $from, string $to, Format $format, array $rejections): void
    {
        if ($rejections === []) {
            return;
        }

        $path = $this->file($from, $to);

        PhpFile::locked($path, static function () use ($path, $format, $rejections): void {
            $entries = PhpFile::read($path);

            foreach ($rejections as $rejection) {
                $entries[TranslationMemory::key($format, $rejection['source'])] = [
                    $format->value,
                    $rejection['source'],
                    $rejection['translation'],
                    $rejection['reason'],
                ];
            }

            PhpFile::write($path, $entries);
        });
    }

    /**
     * The texts that stay in the source language: the ones that the memory has no translation for.
     *
     * @return list<array{source: string, translation: string, reason: string}>
     */
    public function pending(TranslationMemory $memory, string $from, string $to): array
    {
        $pending = [];

        foreach (PhpFile::read($this->file($from, $to)) as $entry) {
            if (!is_array($entry) || !is_string($entry[0] ?? null) || !is_string($entry[1] ?? null)) {
                continue;
            }

            $format = Format::tryFrom($entry[0]);

            if ($format === null || $memory->get($from, $to, $format, $entry[1]) !== null) {
                continue;
            }

            $pending[] = [
                'source' => $entry[1],
                'translation' => is_string($entry[2] ?? null) ? $entry[2] : '',
                'reason' => is_string($entry[3] ?? null) ? $entry[3] : '',
            ];
        }

        return $pending;
    }
}
