<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Strings;

/**
 * The `Plural-Forms` header of a locale, for a file that has no human translation to take it from.
 */
final class PluralForms
{
    /**
     * @var array<string, string>
     */
    private const array BY_LANGUAGE = [
        'fr' => 'nplurals=2; plural=(n > 1);',
        'pt_BR' => 'nplurals=2; plural=(n > 1);',
        'ja' => 'nplurals=1; plural=0;',
        'zh' => 'nplurals=1; plural=0;',
        'ko' => 'nplurals=1; plural=0;',
        'ru' => 'nplurals=3; plural=(n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2);',
        'uk' => 'nplurals=3; plural=(n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2);',
        'pl' => 'nplurals=3; plural=(n==1 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2);',
        'cs' => 'nplurals=3; plural=(n==1) ? 0 : (n>=2 && n<=4) ? 1 : 2;',
    ];

    private const string DEFAULT = 'nplurals=2; plural=n != 1;';

    public static function forLocale(string $locale): string
    {
        return self::BY_LANGUAGE[$locale] ?? self::BY_LANGUAGE[explode('_', $locale)[0]] ?? self::DEFAULT;
    }

    /**
     * The number of forms in a `Plural-Forms` header.
     */
    public static function count(string $header): int
    {
        $matches = [];

        return preg_match('/nplurals\s*=\s*(\d+)/', $header, $matches) === 1 ? max(1, (int) $matches[1]) : 2;
    }
}
