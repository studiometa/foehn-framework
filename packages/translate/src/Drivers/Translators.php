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
     * @throws TranslatorException When the driver is not `bergamot` or `fake`.
     */
    public function for(TargetLanguage $language): Translator
    {
        return match ($language->driver) {
            BergamotTranslator::NAME => new BergamotTranslator(),
            FakeTranslator::NAME => new FakeTranslator(),
            default => throw new TranslatorException(sprintf(
                'Unknown driver "%s" for the language "%s". Use "%s" or "%s".',
                $language->driver,
                $language->code,
                BergamotTranslator::NAME,
                FakeTranslator::NAME,
            )),
        };
    }
}
