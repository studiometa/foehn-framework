<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Contracts;

use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Exceptions\UnavailableException;
use Studiometa\Foehn\Translate\Format;

/**
 * A translation engine.
 *
 * The drivers are `bergamot`, a local engine, and `fake`, for tests.
 */
interface Translator
{
    /**
     * Translate a batch of texts.
     *
     * @param list<string> $texts
     * @param string $from The language code of the texts, as in the engine pair: `en`.
     * @param string $to The language code of the translations: `fr`.
     *
     * @return list<string> The translations, in the order of the texts.
     *
     * @throws UnavailableException When the engine cannot run, with the reason.
     * @throws TranslatorException When the engine fails.
     */
    public function translate(array $texts, string $from, string $to, Format $format): array;

    /**
     * The name of the driver, as `TranslationConfig` gives it: `bergamot`.
     */
    public function name(): string;

    /**
     * The version of the engine or of the model. The translation memory keeps it with each translation.
     */
    public function version(): string;
}
