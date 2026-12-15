<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Tests\Support;

use Studiometa\Foehn\Translate\Contracts\Translator;
use Studiometa\Foehn\Translate\Format;

/**
 * Puts the target language before each text, as the fake driver does, and records its calls.
 */
final class RecordingTranslator implements Translator
{
    /**
     * @var list<array{list<string>, Format}>
     */
    public array $calls = [];

    public function __construct(
        private readonly ?\Closure $answer = null,
    ) {}

    public function translate(array $texts, string $from, string $to, Format $format): array
    {
        $this->calls[] = [$texts, $format];

        return array_map($this->answer ?? static fn(string $text): string => '[' . $to . '] ' . $text, $texts);
    }

    public function name(): string
    {
        return 'recording';
    }

    public function version(): string
    {
        return '7';
    }
}
