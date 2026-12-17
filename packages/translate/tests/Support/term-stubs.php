<?php

declare(strict_types=1);

/**
 * The term functions that the term translation calls, in memory.
 *
 * `$GLOBALS['wp_stub_term_objects']` holds the terms by id, `$GLOBALS['wp_stub_term_meta']` their meta, and
 * `$GLOBALS['wp_stub_update_term']` is the answer of `wp_update_term()` (a WP_Error makes it fail).
 */

if (!function_exists('get_term')) {
    function get_term(int $term, string $taxonomy = ''): ?WP_Term
    {
        return $GLOBALS['wp_stub_term_objects'][$term] ?? null;
    }
}

if (!function_exists('get_term_meta')) {
    function get_term_meta(int $termId, string $key = '', bool $single = false): mixed
    {
        if ($key === '') {
            return $GLOBALS['wp_stub_term_meta'][$termId] ?? [];
        }

        return $GLOBALS['wp_stub_term_meta'][$termId][$key] ?? '';
    }
}

if (!function_exists('update_term_meta')) {
    function update_term_meta(int $termId, string $key, mixed $value): bool
    {
        $GLOBALS['wp_stub_term_meta'][$termId][$key] = wp_unslash($value);

        return true;
    }
}

if (!function_exists('delete_term_meta')) {
    function delete_term_meta(int $termId, string $key): bool
    {
        unset($GLOBALS['wp_stub_term_meta'][$termId][$key]);

        return true;
    }
}

if (!function_exists('wp_update_term')) {
    /**
     * @param array<string, mixed> $args
     * @return array{term_id: int, term_taxonomy_id: int}|WP_Error
     */
    function wp_update_term(int $term, string $taxonomy, array $args = []): array|WP_Error
    {
        wp_stub_record('wp_update_term', compact('term', 'taxonomy', 'args'));

        return $GLOBALS['wp_stub_update_term'] ?? ['term_id' => $term, 'term_taxonomy_id' => $term];
    }
}
