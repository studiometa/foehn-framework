<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Strings;

use Studiometa\Foehn\Translate\PhpFile;

/**
 * The translations that a theme or a package ships for a locale, written by people.
 *
 * It reads `<domain>-<locale>.l10n.php` or `<locale>.l10n.php`, and else the `.mo` file of the same
 * names, in the languages directory of the theme.
 */
final class ShippedTranslations
{
    /**
     * @return array{headers: array<string, string>, entries: array<string, string>} The headers, in lowercase,
     *         and the translations by `context EOT singular`. A plural has its forms joined with NUL.
     *         A string with no translation is not in the entries.
     */
    public function read(string $directory, string $domain, string $locale): array
    {
        $directory = rtrim($directory, '/');

        foreach ([$domain . '-' . $locale, $locale] as $name) {
            if (is_file($directory . '/' . $name . '.l10n.php')) {
                return $this->fromPhp($directory . '/' . $name . '.l10n.php');
            }
        }

        foreach ([$domain . '-' . $locale, $locale] as $name) {
            if (is_file($directory . '/' . $name . '.mo')) {
                return $this->fromMo((string) file_get_contents($directory . '/' . $name . '.mo'));
            }
        }

        return ['headers' => [], 'entries' => []];
    }

    /**
     * @return array{headers: array<string, string>, entries: array<string, string>}
     */
    private function fromPhp(string $path): array
    {
        $data = PhpFile::read($path);
        $messages = $data['messages'] ?? [];
        unset($data['messages']);

        $headers = [];

        foreach ($data as $name => $value) {
            if (!is_string($value)) {
                continue;
            }

            $headers[strtolower((string) $name)] = $value;
        }

        return ['headers' => $headers, 'entries' => $this->translated(is_array($messages) ? $messages : [])];
    }

    /**
     * Read the bytes of a `.mo` file.
     *
     * @return array{headers: array<string, string>, entries: array<string, string>}
     */
    public function fromMo(string $bytes): array
    {
        $empty = ['headers' => [], 'entries' => []];

        if (strlen($bytes) < 28) {
            return $empty;
        }

        $format = match (unpack('V', $bytes)[1]) {
            0x9504_12de => 'V',
            0xde12_0495 => 'N',
            default => null,
        };

        if ($format === null) {
            return $empty;
        }

        $header = unpack("{$format}revision/{$format}total/{$format}originals/{$format}translations", $bytes, 4);

        if ($header === false || $header['revision'] > 0) {
            return $empty;
        }

        $headers = [];
        $messages = [];

        for ($i = 0; $i < $header['total']; $i++) {
            $original = unpack("{$format}length/{$format}offset", $bytes, $header['originals'] + ($i * 8));
            $translation = unpack("{$format}length/{$format}offset", $bytes, $header['translations'] + ($i * 8));

            if ($original === false || $translation === false) {
                continue;
            }

            $key = substr($bytes, $original['offset'], $original['length']);
            $value = rtrim(substr($bytes, $translation['offset'], $translation['length']), "\0");

            if ($key === '') {
                foreach (explode("\n", $value) as $line) {
                    if (!str_contains($line, ':')) {
                        continue;
                    }

                    [$name, $content] = array_map(trim(...), explode(':', $line, 2));
                    $headers[strtolower($name)] = $content;
                }

                continue;
            }

            // A plural has its singular and its plural joined in the key. WordPress keys it by the singular.
            $messages[explode("\0", $key)[0]] = $value;
        }

        return ['headers' => $headers, 'entries' => $this->translated($messages)];
    }

    /**
     * Drop the strings that have no translation.
     *
     * @param array<array-key, mixed> $messages
     *
     * @return array<string, string>
     */
    private function translated(array $messages): array
    {
        $entries = [];

        foreach ($messages as $key => $value) {
            if (!(is_string($value) && trim(str_replace("\0", '', $value)) !== '')) {
                continue;
            }

            $entries[(string) $key] = $value;
        }

        return $entries;
    }
}
