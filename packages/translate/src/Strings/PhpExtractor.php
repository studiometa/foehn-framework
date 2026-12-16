<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Strings;

use PhpToken;

/**
 * The strings of a PHP file: the calls to `__()`, `_x()`, `_n()` and the other translation functions of
 * WordPress, with literal arguments and the given text domain.
 */
final class PhpExtractor
{
    /**
     * @return list<ExtractedString>
     */
    public function extract(string $code, string $domain): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($code),
            static fn(#[\SensitiveParameter] PhpToken $token): bool => !$token->isIgnorable(),
        ));
        $strings = [];

        foreach ($tokens as $index => $token) {
            $function = $this->function($tokens, $index);

            if ($function === null) {
                continue;
            }

            $string = GettextCall::string($function, $this->arguments($tokens, $index + 2), $domain);

            if ($string !== null) {
                $strings[] = $string;
            }
        }

        return $strings;
    }

    /**
     * The name of the translation function that a call at this token is, or null.
     *
     * @param list<PhpToken> $tokens
     */
    private function function(array $tokens, int $index): ?string
    {
        $token = $tokens[$index];

        if (
            !$token->is([T_STRING, T_NAME_FULLY_QUALIFIED])
            || !array_key_exists($index + 1, $tokens)
            || $tokens[$index + 1]->text !== '('
        ) {
            return null;
        }

        $name = ltrim($token->text, '\\');

        if (!GettextCall::knows($name)) {
            return null;
        }

        $previous = $index > 0 ? $tokens[$index - 1] : null;

        if (
            $previous?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW]) === true
        ) {
            return null;
        }

        return $name;
    }

    /**
     * The literal value of each argument of a call, from the token after its opening parenthesis.
     *
     * @param list<PhpToken> $tokens
     *
     * @return list<string|null>
     */
    private function arguments(array $tokens, int $start): array
    {
        $arguments = [];
        $current = [];
        $depth = 0;

        for ($i = $start, $count = count($tokens); $i < $count; $i++) {
            $token = $tokens[$i];

            if ($token->is(['(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;
            } elseif ($token->is([')', ']', '}'])) {
                if ($depth === 0) {
                    break;
                }

                $depth--;
            } elseif ($depth === 0 && $token->text === ',') {
                $arguments[] = $this->literal($current);
                $current = [];

                continue;
            }

            $current[] = $token;
        }

        if ($current !== []) {
            $arguments[] = $this->literal($current);
        }

        return $arguments;
    }

    /**
     * The value of an argument made of strings joined with dots, or null.
     *
     * @param list<PhpToken> $tokens
     */
    private function literal(array $tokens): ?string
    {
        $value = '';

        foreach ($tokens as $position => $token) {
            if (($position % 2) === 1) {
                if ($token->text !== '.') {
                    return null;
                }

                continue;
            }

            if (!$token->is(T_CONSTANT_ENCAPSED_STRING)) {
                return null;
            }

            $value .= $this->unquote($token->text);
        }

        return (count($tokens) % 2) === 1 ? $value : null;
    }

    private function unquote(string $literal): string
    {
        $body = substr($literal, 1, -1);

        if ($literal[0] === "'") {
            return strtr($body, ['\\\\' => '\\', "\\'" => "'"]);
        }

        return stripcslashes($body);
    }
}
