<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Drivers;

use Studiometa\Foehn\Bergamot\Bergamot;
use Studiometa\Foehn\Bergamot\Format as EngineFormat;
use Studiometa\Foehn\Bergamot\TranslationException;
use Studiometa\Foehn\Bergamot\UnavailableException as EngineUnavailableException;
use Studiometa\Foehn\Translate\Contracts\Translator;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Exceptions\UnavailableException;
use Studiometa\Foehn\Translate\Format;

/**
 * The local engine of `studiometa/foehn-bergamot`. The pair is `<from>-<to>`.
 *
 * The package only suggests `studiometa/foehn-bergamot`. Without it, `translate()` throws an
 * `UnavailableException` that says to install it.
 */
final readonly class BergamotTranslator implements Translator
{
    public const NAME = 'bergamot';

    /**
     * @param int $timeout Seconds for one batch.
     */
    public function __construct(
        private ?Bergamot $engine = null,
        private int $timeout = 120,
    ) {}

    public function translate(array $texts, string $from, string $to, Format $format): array
    {
        if ($texts === []) {
            return [];
        }

        $engine = $this->engine();

        try {
            return $engine->translate(
                $from . '-' . $to,
                array_values($texts),
                $format === Format::Html ? EngineFormat::Html : EngineFormat::Text,
                $this->timeout,
            );
        } catch (EngineUnavailableException $exception) {
            throw new UnavailableException($exception->getMessage(), 0, $exception);
        } catch (TranslationException $exception) {
            throw new TranslatorException($exception->getMessage(), 0, $exception);
        }
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function version(): string
    {
        return 'bergamot';
    }

    private function engine(): Bergamot
    {
        if (!class_exists(Bergamot::class)) {
            throw new UnavailableException(
                'studiometa/foehn-bergamot is not installed. Run "composer require studiometa/foehn-bergamot".',
            );
        }

        return $this->engine ?? new Bergamot();
    }
}
