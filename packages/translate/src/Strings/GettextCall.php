<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Strings;

/**
 * What the arguments of a call to a translation function mean.
 *
 * @internal
 */
final class GettextCall
{
    /**
     * For each function, the position of its text, plural, context and domain arguments.
     *
     * @var array<string, array{int, int|null, int|null, int}>
     */
    private const array SIGNATURES = [
        '__' => [0, null, null, 1],
        '_e' => [0, null, null, 1],
        'esc_html__' => [0, null, null, 1],
        'esc_attr__' => [0, null, null, 1],
        'esc_html_e' => [0, null, null, 1],
        'esc_attr_e' => [0, null, null, 1],
        '_x' => [0, null, 1, 2],
        '_ex' => [0, null, 1, 2],
        'esc_html_x' => [0, null, 1, 2],
        'esc_attr_x' => [0, null, 1, 2],
        '_n' => [0, 1, null, 3],
        '_n_noop' => [0, 1, null, 2],
        '_nx' => [0, 1, 3, 4],
        '_nx_noop' => [0, 1, 2, 3],
    ];

    public static function knows(string $function): bool
    {
        return array_key_exists($function, self::SIGNATURES);
    }

    /**
     * The string of a call, or null when the call is not for this domain or an argument is not a literal.
     *
     * @param list<string|null> $arguments The literal value of each argument, null for one that is not a literal.
     */
    public static function string(string $function, array $arguments, string $domain): ?ExtractedString
    {
        if (!array_key_exists($function, self::SIGNATURES)) {
            return null;
        }

        [$text, $plural, $context, $domainAt] = self::SIGNATURES[$function];

        $singular = $arguments[$text] ?? null;

        if (($arguments[$domainAt] ?? null) !== $domain || $singular === null || $singular === '') {
            return null;
        }

        $pluralText = null;

        if ($plural !== null) {
            $pluralText = $arguments[$plural] ?? null;

            if ($pluralText === null) {
                return null;
            }
        }

        $contextText = null;

        if ($context !== null) {
            $contextText = $arguments[$context] ?? null;

            if ($contextText === null) {
                return null;
            }
        }

        return new ExtractedString($singular, $pluralText, $contextText);
    }
}
