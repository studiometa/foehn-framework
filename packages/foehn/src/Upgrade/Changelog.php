<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Upgrade;

/**
 * The entries of a `CHANGELOG.md` in the Keep a Changelog format that the release
 * writes.
 *
 * - `## 0.13.6 - 2026-12-07` or `## [0.5.10] - 2026-08-26` starts a version.
 *   `## [Unreleased]` and any heading without a version start a block that is skipped.
 * - `### Added`, `### Changed` and the other `###` headings start a section.
 * - Each `- ` list item of a version is one entry. An item before the first `###`
 *   heading of its version (some early versions have them) has the section `''`. The lines indented under it (more
 *   paragraphs, a table, a nested list) are part of it.
 * - A summary paragraph under a version, and the link definitions
 *   (`[#430]: https://…`), are not entries.
 *
 * A reference to a link definition, such as `([#430])`, loses its brackets:
 * `(#430)`. The definitions are not printed, so the brackets would point at nothing.
 */
final readonly class Changelog
{
    private const string VERSION_HEADING = '/^##\s+\[?v?(\d+(?:\.\d+)*(?:-[0-9A-Za-z.-]+)?)\]?(?:\s|$)/';

    private const string BREAKING = '/^\*\*breaking:?\*\*/i';

    /**
     * @param list<ChangelogEntry> $entries In the order of the file: newest version first.
     */
    public function __construct(
        public array $entries,
    ) {}

    public static function parse(string $markdown): self
    {
        $entries = [];
        $links = [];
        $version = null;
        $section = '';
        /** @var list<string>|null $item */
        $item = null;

        $flush = static function () use (&$item, &$entries, &$version, &$section): void {
            if ($item === null || $version === null) {
                $item = null;

                return;
            }

            while ($item !== [] && trim((string) end($item)) === '') {
                array_pop($item);
            }

            $text = implode("\n", $item);
            $entries[] = [$version, $section, $text];
            $item = null;
        };

        foreach (preg_split('/\R/', $markdown) ?: [] as $line) {
            if (str_starts_with($line, '#')) {
                $flush();

                if (str_starts_with($line, '### ')) {
                    $section = trim(substr($line, 4));

                    continue;
                }

                if (str_starts_with($line, '## ')) {
                    $version = preg_match(self::VERSION_HEADING, $line, $matches) === 1 ? $matches[1] : null;
                    $section = '';
                }

                continue;
            }

            if (preg_match('/^\[([^\]]+)\]:\s*\S/', $line, $matches) === 1) {
                $flush();
                $links[$matches[1]] = true;

                continue;
            }

            if (str_starts_with($line, '- ') || $line === '-') {
                $flush();
                $item = $version === null ? null : [substr($line, 2)];

                continue;
            }

            if ($item === null) {
                continue;
            }

            if (trim($line) === '') {
                $item[] = '';

                continue;
            }

            if (!str_starts_with($line, ' ') && !str_starts_with($line, "\t")) {
                // Prose at the left margin ends the item.
                $flush();

                continue;
            }

            // Remove the indent of the item ("- " is two characters wide).
            $item[] = preg_replace('/^ {1,2}|^\t/', '', $line) ?? $line;
        }

        $flush();

        return new self(array_map(static function (array $entry) use ($links): ChangelogEntry {
            [$version, $section, $text] = $entry;
            $text = self::unlinkReferences($text, $links);

            return new ChangelogEntry($version, $section, preg_match(self::BREAKING, $text) === 1, $text);
        }, $entries));
    }

    /**
     * A version as `--from` or Composer gives it, without a `v` prefix, or null when it
     * is not a release version (`dev-main`, `1.x-dev`).
     */
    public static function version(string $version): ?string
    {
        $version = ltrim(trim($version), 'vV');

        return preg_match('/^\d+(?:\.\d+){0,2}(?:-[0-9A-Za-z.]+)?$/', $version) === 1
        && !str_ends_with(strtolower($version), '-dev')
            ? $version
            : null;
    }

    /**
     * The entries of the versions after `$from`, up to `$to` included, oldest version
     * first. The entries of one version keep the order of the file.
     *
     * @param string|null $to Null: no upper bound.
     * @return list<ChangelogEntry>
     */
    public function between(string $from, ?string $to): array
    {
        $versions = [];

        foreach ($this->entries as $entry) {
            if (
                version_compare($entry->version, $from, '<=')
                || $to !== null && version_compare($entry->version, $to, '>')
            ) {
                continue;
            }

            $versions[$entry->version][] = $entry;
        }

        uksort($versions, static fn(string $a, string $b): int => version_compare((string) $a, (string) $b));

        return array_merge(...array_values($versions));
    }

    /**
     * `[#430]` → `#430`, for each label that has a link definition in the file. An
     * inline link (`[text](url)`) and a full reference (`[text][label]`) stay.
     *
     * @param array<string, true> $links
     */
    private static function unlinkReferences(string $text, array $links): string
    {
        return (string) preg_replace_callback(
            '/\[([^\[\]]+)\](?![(\[:])/',
            static fn(array $match): string => isset($links[$match[1]]) ? $match[1] : $match[0],
            $text,
        );
    }
}
