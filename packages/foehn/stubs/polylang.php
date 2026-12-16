<?php

/**
 * Polylang stubs for static analysis.
 *
 * Only what Føhn calls, from the public API of free Polylang. Polylang is a plugin of
 * the site, not a dependency of the framework: these declarations are never loaded at
 * runtime.
 *
 * @see https://polylang.pro/doc/function-reference/
 */

/**
 * @param array{fields?: string, hide_empty?: bool} $args
 * @return list<string>
 */
function pll_languages_list(array $args = []): array {}

function pll_default_language(string $field = 'slug'): string|false {}

function pll_current_language(string $field = 'slug'): string|false {}

function pll_is_translated_post_type(string $post_type): bool {}

function pll_is_translated_taxonomy(string $taxonomy): bool {}

function pll_get_post_language(int $post_id, string $field = 'slug'): string|false {}

function pll_get_term_language(int $term_id, string $field = 'slug'): string|false {}

/**
 * @return array<string, int>
 */
function pll_get_post_translations(int $post_id): array {}

/**
 * @return array<string, int>
 */
function pll_get_term_translations(int $term_id): array {}

function pll_home_url(string $lang = ''): string {}

/**
 * @param array{raw?: bool, hide_if_empty?: bool} $args
 * @return string|array<string, array{slug: string, name: string, url: string, current_lang: bool, no_translation: bool}>|null
 */
function pll_the_languages(array $args = []): string|array|null {}

class PLL_Language
{
    public string $slug = '';

    public int $term_id = 0;
}

class PLL_Model
{
    /**
     * @param string|int $value A slug, a locale, a term id or a term taxonomy id.
     */
    public function get_language($value): PLL_Language|false {}
}

class PLL_Base
{
    public PLL_Model $model;
}

/**
 * The strings of the screen "Languages > Translations".
 */
class PLL_Admin_Strings
{
    /**
     * @return array<string, mixed> The registered strings: name, string, context and multiline of each.
     */
    public static function &get_strings(): array {}
}

/**
 * The translations of the strings of a language, stored in its language term.
 */
class PLL_MO extends MO
{
    public function import_from_db(PLL_Language $lang): void {}

    public function export_to_db(PLL_Language $lang): void {}

    public function delete_entry(string $string): void {}

    public function translate_if_any(string $source): string {}
}
