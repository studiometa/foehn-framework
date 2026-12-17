<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Drivers;

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Contracts\Translator;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;

/**
 * The translator of each language: the driver that `TranslationConfig` names.
 */
final readonly class Translators
{
    /**
     * @param array<string, Translator> $drivers Translators that take the place of a driver, by driver name.
     */
    public function __construct(
        private array $drivers = [],
    ) {}

    /**
     * @throws TranslatorException When the driver is not `bergamot` or `fake`.
     */
    public function for(TargetLanguage $language): Translator
    {
        return (
            $this->drivers[$language->driver] ?? match ($language->driver) {
                BergamotTranslator::NAME => new BergamotTranslator(),
                FakeTranslator::NAME => new FakeTranslator(),
                default => throw new TranslatorException(sprintf(
                    'Unknown driver "%s" for the language "%s". Use "%s" or "%s".',
                    $language->driver,
                    $language->code,
                    BergamotTranslator::NAME,
                    FakeTranslator::NAME,
                )),
            }
        );
    }
}
