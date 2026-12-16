<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Drivers;

use Studiometa\Foehn\Translate\Contracts\Translator;
use Studiometa\Foehn\Translate\Format;

/**
 * A deterministic translator for tests: it puts the target language before each text, `[fr] Hello`.
 * The text itself stays as it is, so its tags and placeholders are kept.
 */
final readonly class FakeTranslator implements Translator
{
    public const NAME = 'fake';

    public function translate(array $texts, string $from, string $to, Format $format): array
    {
        return array_map(static fn(string $text): string => '[' . $to . '] ' . $text, array_values($texts));
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function version(): string
    {
        return '1';
    }
}
