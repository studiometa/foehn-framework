<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Strings;

use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Source;
use Twig\Token;

/**
 * The strings of a Twig template: the calls to `__()`, `_x()`, `_n()` and the other translation functions,
 * with literal arguments and the given text domain.
 *
 * It reads the tokens of Twig's lexer and not the syntax tree. The parser would fail on each function,
 * filter or tag that an extension of the theme defines, and the lexer needs none of them.
 */
final class TwigExtractor
{
    private ?Environment $twig = null;

    /**
     * @return list<ExtractedString>
     *
     * @throws \Twig\Error\SyntaxError When the template cannot be tokenized.
     */
    public function extract(string $template, string $domain, string $name = 'template'): array
    {
        $stream = ($this->twig ??= new Environment(new ArrayLoader()))->tokenize(new Source($template, $name));
        $tokens = [];

        while (!$stream->isEOF()) {
            $tokens[] = $stream->next();
        }

        $strings = [];

        foreach ($tokens as $index => $token) {
            $function = $this->function($tokens, $index);

            if ($function === null) {
                $string = $this->pluralFilter($tokens, $index, $domain);

                if ($string !== null) {
                    $strings[] = $string;
                }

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
     * @param list<Token> $tokens
     */
    private function function(array $tokens, int $index): ?string
    {
        $token = $tokens[$index];

        if (!$token->test(Token::NAME_TYPE) || !GettextCall::knows((string) $token->getValue())) {
            return null;
        }

        if (!array_key_exists($index + 1, $tokens) || $tokens[$index + 1]->getValue() !== '(') {
            return null;
        }

        // `post.__(`, and `value|__(`, are not the function.
        $previous = $index > 0 ? $tokens[$index - 1] : null;

        if ($previous !== null && in_array($previous->getValue(), ['.', '|'], true)) {
            return null;
        }

        return (string) $token->getValue();
    }

    /**
     * The string of a filter `value|plural('%d cat', '%d cats')`: the filter that a theme writes over `_n()`.
     * Its arguments are the two forms, and its text domain is the one of the theme.
     *
     * @param list<Token> $tokens
     */
    private function pluralFilter(array $tokens, int $index, string $domain): ?ExtractedString
    {
        $token = $tokens[$index];

        if (
            !$token->test(Token::NAME_TYPE)
            || $token->getValue() !== 'plural'
            || $index === 0
            || $tokens[$index - 1]->getValue() !== '|'
            || ($tokens[$index + 1] ?? null)?->getValue() !== '('
        ) {
            return null;
        }

        $arguments = $this->arguments($tokens, $index + 2);

        return GettextCall::string('_n', [$arguments[0] ?? null, $arguments[1] ?? null, null, $domain], $domain);
    }

    /**
     * @param list<Token> $tokens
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
            $value = $token->getValue();

            if ($token->test(Token::STRING_TYPE)) {
                $current[] = $token;

                continue;
            }

            if (in_array($value, ['(', '[', '{'], true)) {
                $depth++;
            } elseif (in_array($value, [')', ']', '}'], true)) {
                if ($depth === 0) {
                    break;
                }

                $depth--;
            } elseif ($depth === 0 && $value === ',') {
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
     * The value of an argument made of strings joined with `~`, or null.
     *
     * @param list<Token> $tokens
     */
    private function literal(array $tokens): ?string
    {
        $value = '';

        foreach ($tokens as $position => $token) {
            if (($position % 2) === 1) {
                if ($token->getValue() !== '~') {
                    return null;
                }

                continue;
            }

            if (!$token->test(Token::STRING_TYPE)) {
                return null;
            }

            $value .= (string) $token->getValue();
        }

        return (count($tokens) % 2) === 1 ? $value : null;
    }
}
