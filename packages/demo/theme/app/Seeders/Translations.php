<?php

declare(strict_types=1);

namespace Demo\Seeders;

use RuntimeException;
use WP_Term;

/**
 * The French translations the seeders write next to the English content.
 *
 * English is the default language and French its translation. Each seeder writes
 * the two versions of a post or a term, then links them here, so the language
 * switcher of a page links its translation and /fr/ lists the French content only.
 *
 * Free Polylang does not share a slug between two languages, so a French post or
 * term has a slug of its own: from its French name, or the English slug with `-fr`
 * when the two names are the same.
 */
final class Translations
{
    /**
     * Give a post and its French translation their language, and link them.
     */
    public static function posts(int $english, int $french): void
    {
        pll_set_post_language($english, 'en');
        pll_set_post_language($french, 'fr');
        pll_save_post_translations(['en' => $english, 'fr' => $french]);
    }

    /**
     * The French translation of a post, found by the type and slug of the English post.
     */
    public static function french(string $type, string $slug): int
    {
        $english = get_page_by_path($slug, OBJECT, $type);
        $french = $english === null ? 0 : (int) pll_get_post($english->ID, 'fr');

        if ($french === 0) {
            throw new RuntimeException("the {$type} {$slug} has no French translation. Run its seeder first.");
        }

        return $french;
    }

    /**
     * A term and its French translation, each found by slug and created when missing.
     *
     * @return array{en: int, fr: int} The term ids, by language
     */
    public static function term(string $taxonomy, string $slug, string $english, string $french): array
    {
        $frenchSlug = sanitize_title($french);

        $ids = [
            'en' => self::findOrCreateTerm($taxonomy, $slug, $english),
            'fr' => self::findOrCreateTerm($taxonomy, $frenchSlug === $slug ? $slug . '-fr' : $frenchSlug, $french),
        ];

        pll_set_term_language($ids['en'], 'en');
        pll_set_term_language($ids['fr'], 'fr');
        pll_save_term_translations($ids);

        return $ids;
    }

    private static function findOrCreateTerm(string $taxonomy, string $slug, string $name): int
    {
        $term = get_term_by('slug', $slug, $taxonomy);

        if ($term instanceof WP_Term) {
            return $term->term_id;
        }

        $created = wp_insert_term($name, $taxonomy, ['slug' => $slug]);

        if (is_wp_error($created)) {
            throw new RuntimeException(
                "could not create the {$taxonomy} term {$slug}: " . $created->get_error_message(),
            );
        }

        return (int) $created['term_id'];
    }
}
