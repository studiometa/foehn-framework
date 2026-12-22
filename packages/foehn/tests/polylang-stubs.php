<?php

declare(strict_types=1);

/**
 * Polylang, as far as Føhn calls it, answering from globals a test sets.
 *
 * Loaded for every test, like the Rank Math stubs: the functions cannot be undefined, so
 * Polylang is "installed" for the whole suite, and it has no language until a test sets
 * `$GLOBALS['pll_stub_languages']` (code => name). The first language is the default.
 * `pll_stub_current` is the current language (null: none, "all languages" in the
 * admin), `pll_stub_post_translations` and `pll_stub_term_translations` map an id to
 * its translations (code => id), the object itself included, which also gives its
 * language. Every post type is translated, except those in
 * `pll_stub_untranslated_post_types`, and every taxonomy, except those in
 * `pll_stub_untranslated_taxonomies`. `pll_stub_switcher_urls` gives the URL of the
 * current page in each language (code => URL) to `pll_the_languages()`: a language
 * without one has no translation. `wp_stub_reset()` empties them all.
 */

if (!function_exists('pll_languages_list')) {
    /**
     * @param array{fields?: string} $args
     * @return list<string>
     */
    function pll_languages_list(array $args = []): array
    {
        $languages = $GLOBALS['pll_stub_languages'] ?? [];

        return ($args['fields'] ?? 'slug') === 'name' ? array_values($languages) : array_keys($languages);
    }
}

if (!function_exists('pll_default_language')) {
    function pll_default_language(string $field = 'slug'): string|false
    {
        $codes = array_keys($GLOBALS['pll_stub_languages'] ?? []);

        return $codes[0] ?? false;
    }
}

if (!function_exists('pll_current_language')) {
    function pll_current_language(string $field = 'slug'): string|false
    {
        return $GLOBALS['pll_stub_current'] ?? false;
    }
}

if (!function_exists('pll_is_translated_post_type')) {
    function pll_is_translated_post_type(string $post_type): bool
    {
        return !in_array($post_type, $GLOBALS['pll_stub_untranslated_post_types'] ?? [], true);
    }
}

if (!function_exists('pll_is_translated_taxonomy')) {
    function pll_is_translated_taxonomy(string $taxonomy): bool
    {
        return !in_array($taxonomy, $GLOBALS['pll_stub_untranslated_taxonomies'] ?? [], true);
    }
}

if (!function_exists('PLL')) {
    /**
     * The Polylang object, that a test puts in `$GLOBALS['polylang']`.
     */
    function PLL(): ?object
    {
        return $GLOBALS['polylang'] ?? null;
    }
}

if (!function_exists('pll_get_post_language')) {
    function pll_get_post_language(int $post_id, string $field = 'slug'): string|false
    {
        $language = array_search($post_id, $GLOBALS['pll_stub_post_translations'][$post_id] ?? [], true);

        return is_string($language) ? $language : false;
    }
}

if (!function_exists('pll_get_term_language')) {
    function pll_get_term_language(int $term_id, string $field = 'slug'): string|false
    {
        $language = array_search($term_id, $GLOBALS['pll_stub_term_translations'][$term_id] ?? [], true);

        return is_string($language) ? $language : false;
    }
}

if (!function_exists('pll_get_post_translations')) {
    /**
     * @return array<string, int>
     */
    function pll_get_post_translations(int $post_id): array
    {
        return $GLOBALS['pll_stub_post_translations'][$post_id] ?? [];
    }
}

if (!function_exists('pll_get_term_translations')) {
    /**
     * @return array<string, int>
     */
    function pll_get_term_translations(int $term_id): array
    {
        return $GLOBALS['pll_stub_term_translations'][$term_id] ?? [];
    }
}

if (!function_exists('pll_set_post_language')) {
    function pll_set_post_language(int $post_id, string $lang): void
    {
        wp_stub_record('pll_set_post_language', compact('post_id', 'lang'));
    }
}

if (!function_exists('pll_set_term_language')) {
    function pll_set_term_language(int $term_id, string $lang): void
    {
        wp_stub_record('pll_set_term_language', compact('term_id', 'lang'));
    }
}

if (!function_exists('pll_save_post_translations')) {
    /**
     * @param array<string, int> $arr
     */
    function pll_save_post_translations(array $arr): void
    {
        wp_stub_record('pll_save_post_translations', compact('arr'));
    }
}

if (!function_exists('pll_save_term_translations')) {
    /**
     * @param array<string, int> $arr
     */
    function pll_save_term_translations(array $arr): void
    {
        wp_stub_record('pll_save_term_translations', compact('arr'));
    }
}

if (!function_exists('pll_the_languages')) {
    /**
     * The raw switcher of Polylang, with only the keys that Føhn reads.
     *
     * @param array{raw?: bool, hide_if_empty?: bool} $args
     * @return array<string, array{slug: string, name: string, url: string, current_lang: bool, no_translation: bool}>
     */
    function pll_the_languages(array $args = []): array
    {
        $current = $GLOBALS['pll_stub_current'] ?? pll_default_language();
        $urls = $GLOBALS['pll_stub_switcher_urls'] ?? [];
        $elements = [];

        foreach ($GLOBALS['pll_stub_languages'] ?? [] as $code => $name) {
            $elements[$code] = [
                'slug' => $code,
                'name' => $name,
                'url' => $urls[$code] ?? pll_home_url($code),
                'current_lang' => $code === $current,
                'no_translation' => !isset($urls[$code]),
            ];
        }

        return $elements;
    }
}

if (!function_exists('pll_home_url')) {
    function pll_home_url(string $lang = ''): string
    {
        return home_url($lang === pll_default_language() ? '/' : '/' . $lang . '/');
    }
}

if (!function_exists('pll_get_term')) {
    /**
     * The translation of a term in a language, from `pll_stub_term_translations`.
     */
    function pll_get_term(int $term_id, string $lang = ''): int|false
    {
        return $GLOBALS['pll_stub_term_translations'][$term_id][$lang] ?? false;
    }
}

if (!function_exists('pll_insert_term')) {
    /**
     * Records the call, and answers the id in `pll_stub_insert_term` (a WP_Error when it is an error).
     *
     * @param array<string, mixed> $args
     * @return array{term_id: int, term_taxonomy_id: int}|\WP_Error
     */
    function pll_insert_term(string $term, string $taxonomy, string $language, array $args = []): array|\WP_Error
    {
        wp_stub_record('pll_insert_term', compact('term', 'taxonomy', 'language', 'args'));

        $result = $GLOBALS['pll_stub_insert_term'] ?? 100;

        return $result instanceof \WP_Error ? $result : ['term_id' => $result, 'term_taxonomy_id' => $result];
    }
}

if (!function_exists('get_post_taxonomies')) {
    /**
     * @return list<string>
     */
    function get_post_taxonomies(int $post = 0): array
    {
        return $GLOBALS['wp_stub_post_taxonomies'][$post] ?? [];
    }
}

if (!function_exists('get_the_terms')) {
    /**
     * @return list<\WP_Term>|false
     */
    function get_the_terms(int $post, string $taxonomy): array|false
    {
        return $GLOBALS['wp_stub_post_terms'][$post][$taxonomy] ?? false;
    }
}

if (!function_exists('wp_get_object_terms')) {
    /**
     * @param array<string, mixed> $args
     * @return list<int>
     */
    function wp_get_object_terms(int $post, string $taxonomy, array $args = []): array
    {
        return array_map(
            static fn(\WP_Term $term): int => $term->term_id,
            $GLOBALS['wp_stub_post_terms'][$post][$taxonomy] ?? [],
        );
    }
}

if (!function_exists('wp_set_object_terms')) {
    /**
     * @param list<int> $terms
     */
    function wp_set_object_terms(int $post, array $terms, string $taxonomy): void
    {
        wp_stub_record('wp_set_object_terms', compact('post', 'terms', 'taxonomy'));
    }
}
