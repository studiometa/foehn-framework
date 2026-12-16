<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Console;

use InvalidArgumentException;
use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Config\TranslationConfig;

/**
 * The languages that a command works on: the option `--language` as a code or a comma-separated list of codes,
 * or all the languages of the config.
 */
final readonly class Languages
{
    /**
     * @param array<string, string> $assocArgs
     *
     * @return array<string, TargetLanguage>
     *
     * @throws InvalidArgumentException When a code is not in `TranslationConfig::$languages`.
     */
    public static function select(TranslationConfig $config, array $assocArgs): array
    {
        $value = $assocArgs['language'] ?? null;

        if ($value === null) {
            return $config->targets();
        }

        $targets = [];

        foreach (explode(',', $value) as $code) {
            $code = trim($code);

            if ($code !== '') {
                $targets[$code] = $config->target($code);
            }
        }

        return $targets !== [] ? $targets : $config->targets();
    }
}
