<?php

declare(strict_types=1);

/**
 * WPML, as far as Føhn calls it, answering from globals a test sets.
 *
 * WPML answers through filters, not functions, so it is not "installed" for the whole
 * suite as Polylang is: `wpml_stub_install()` adds its filters, and `wp_stub_reset()`
 * removes them with every other filter. A test then sets:
 *
 * - `wpml_stub_languages`: the active languages, code => native name. The first one is
 *   the default language.
 * - `wpml_stub_current`: the current language (`all` for "all languages" in the admin).
 *   The default language when it is not set.
 * - `wpml_stub_post_translations` and `wpml_stub_term_translations`: an id (a term id
 *   for terms) => its translations (code => id), the object itself included.
 * - `wpml_stub_untranslated_post_types` and `wpml_stub_untranslated_taxonomies`.
 * - `wpml_stub_switcher_urls`: the URL of the current page in each language (code =>
 *   URL). A language without one is `missing`, with the URL of its home page.
 *
 * The language of a term is looked up by its `term_taxonomy_id`, as WPML does: a stub
 * term has the same `term_taxonomy_id` as `term_id` unless the test sets another one in
 * `wpml_stub_term_taxonomy_ids` (term_taxonomy_id => term_id).
 */
function wpml_stub_install(): void
{
    add_filter(
        'wpml_active_languages',
        static function (mixed $value, mixed $args = null): array {
            $current = wpml_stub_current();
            $urls = $GLOBALS['wpml_stub_switcher_urls'] ?? [];
            $languages = [];

            foreach ($GLOBALS['wpml_stub_languages'] ?? [] as $code => $name) {
                $languages[$code] = [
                    'code' => $code,
                    'id' => (string) (count($languages) + 1),
                    'native_name' => $name,
                    'translated_name' => $name,
                    'language_code' => $code,
                    'active' => $code === $current ? '1' : 0,
                    'missing' => isset($urls[$code]) ? 0 : 1,
                    'url' => $urls[$code] ?? wpml_stub_home($code),
                ];
            }

            return $languages;
        },
        10,
        2,
    );

    add_filter('wpml_default_language', static fn(): ?string => wpml_stub_default());
    add_filter('wpml_current_language', static fn(): ?string => $GLOBALS['wpml_stub_current'] ?? wpml_stub_default());

    add_filter(
        'wpml_is_translated_post_type',
        static fn(mixed $value, string $postType): bool => !in_array(
            $postType,
            $GLOBALS['wpml_stub_untranslated_post_types'] ?? [],
            true,
        ),
        10,
        2,
    );

    add_filter(
        'wpml_is_translated_taxonomy',
        static fn(mixed $value, string $taxonomy): bool => !in_array(
            $taxonomy,
            $GLOBALS['wpml_stub_untranslated_taxonomies'] ?? [],
            true,
        ),
        10,
        2,
    );

    add_filter(
        'wpml_element_language_code',
        static function (mixed $value, array $element): ?string {
            $id = (int) $element['element_id'];
            $taxonomy = $element['element_type'] !== 'post' && !wpml_stub_is_post_type($element['element_type']);

            if ($taxonomy) {
                $termId = $GLOBALS['wpml_stub_term_taxonomy_ids'][$id] ?? $id;
                $translations = $GLOBALS['wpml_stub_term_translations'][$termId] ?? [];
                $language = array_search($termId, $translations, true);
            } else {
                $language = array_search($id, $GLOBALS['wpml_stub_post_translations'][$id] ?? [], true);
            }

            return is_string($language) ? $language : null;
        },
        10,
        2,
    );

    add_filter(
        'wpml_object_id',
        static function (mixed $id, string $type, bool $returnOriginal = false, ?string $language = null): ?int {
            $key = wpml_stub_is_post_type($type) ? 'wpml_stub_post_translations' : 'wpml_stub_term_translations';
            $translation = $GLOBALS[$key][(int) $id][$language ?? wpml_stub_current()] ?? null;

            return $translation ?? ($returnOriginal ? (int) $id : null);
        },
        10,
        4,
    );

    add_filter(
        'wpml_permalink',
        static function (string $url, ?string $language = null): string {
            $language ??= wpml_stub_current();

            return $language === wpml_stub_default() ? $url : rtrim($url, '/') . '/' . $language . '/';
        },
        10,
        2,
    );
}

/**
 * Whether the stub treats a WPML element type as a post type: the post types the tests
 * use. Anything else is a taxonomy.
 */
function wpml_stub_is_post_type(string $type): bool
{
    return in_array($type, ['post', 'page', 'place', 'project', 'attachment'], true);
}

function wpml_stub_default(): ?string
{
    $codes = array_keys($GLOBALS['wpml_stub_languages'] ?? []);

    return $codes[0] ?? null;
}

function wpml_stub_current(): ?string
{
    return $GLOBALS['wpml_stub_current'] ?? wpml_stub_default();
}

function wpml_stub_home(string $language): string
{
    return $language === wpml_stub_default() ? home_url('/') : home_url('/' . $language . '/');
}
