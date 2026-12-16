<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Config;

/**
 * A language that Føhn translates into, as `TranslationConfig` declares it.
 */
final readonly class TargetLanguage
{
    /**
     * @param string $code The language code: `fr`.
     * @param string $locale The WordPress locale: `fr_FR`.
     * @param string $pair The engine pair, `<from>-<to>`: `en-fr`.
     * @param string $driver The name of the driver: `bergamot`.
     */
    public function __construct(
        public string $code,
        public string $locale,
        public string $pair,
        public string $driver,
    ) {}

    /**
     * The language code of the texts.
     */
    public function from(): string
    {
        return explode('-', $this->pair, 2)[0];
    }

    /**
     * The language code of the translations.
     */
    public function to(): string
    {
        return explode('-', $this->pair, 2)[1] ?? $this->code;
    }
}
