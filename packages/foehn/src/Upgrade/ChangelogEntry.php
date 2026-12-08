<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Upgrade;

/**
 * One list item of `CHANGELOG.md`: the version and the section it is in, and its text.
 *
 * `text` is the item without its `- ` marker. The lines of a multi-line item (a
 * paragraph or a table indented under it) keep their order, with the indent of the
 * item removed.
 */
final readonly class ChangelogEntry
{
    public function __construct(
        public string $version,
        public string $section,
        public bool $breaking,
        public string $text,
    ) {}

    /**
     * @return array{version: string, section: string, breaking: bool, text: string}
     */
    public function toArray(): array
    {
        return [
            'version' => $this->version,
            'section' => $this->section,
            'breaking' => $this->breaking,
            'text' => $this->text,
        ];
    }
}
