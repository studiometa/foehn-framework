<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Strings;

/**
 * What `StringsTranslator` made for one locale.
 */
final readonly class LocaleResult
{
    /**
     * @param array<string, string> $headers The headers of the file, in lowercase.
     * @param array<string, string> $messages The translations of the file, by `context EOT singular`.
     * @param int $shipped The strings that a human translation covers.
     * @param int $remembered The strings that the translation memory covers.
     * @param int $translated The strings that the engine translated in this run.
     * @param int $rejected The texts that the engine translated and the validation refused.
     * @param int $untranslated The strings with no translation, which WordPress shows in the source language.
     * @param bool $timedOut Whether the time budget ended the run before the last batch.
     * @param list<array{source: string, translation: string, reason: string}> $rejections The rejected texts, with the
     *        translation of the engine and the reason.
     */
    public function __construct(
        public array $headers,
        public array $messages,
        public int $shipped,
        public int $remembered,
        public int $translated,
        public int $rejected,
        public int $untranslated,
        public bool $timedOut,
        public array $rejections = [],
    ) {}
}
