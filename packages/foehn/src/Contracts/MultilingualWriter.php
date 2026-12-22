<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Contracts;

use WP_Post;
use WP_Term;

/**
 * What Føhn asks a multilingual plugin to write: the language of a post or a term, the
 * link between its translations, and what a new translation of a post copies from its source.
 *
 * It is separate from {@see Multilingual}, which only reads, so an adapter that cannot
 * write still answers the reads. Only the Polylang adapter implements it.
 * {@see \Studiometa\Foehn\multilingualWriter()} gives it, or null when Polylang is not
 * active.
 */
interface MultilingualWriter
{
    /**
     * Give a post or a term a language, by its code.
     */
    public function setLanguage(WP_Post|WP_Term $object, string $code): void;

    /**
     * Link posts or terms as the translations of one another.
     *
     * The plugin replaces the group of each id with this one: give every translation
     * that the group must keep.
     *
     * @param array<string, int> $codeToId The id of the translation in each language, by code
     * @param 'post'|'term' $type
     */
    public function linkTranslations(array $codeToId, string $type): void;

    /**
     * Copy to a translation what the plugin copies when a person adds it: the terms that have a translation,
     * the featured image, the page template, the date when the plugin synchronizes it, and the meta that the
     * plugin is set to copy.
     *
     * Call it after {@see self::setLanguage()} and {@see self::linkTranslations()}.
     */
    public function copyPost(WP_Post $from, WP_Post $to, string $code): void;

    /**
     * Give a translation the terms of its source that have a translation, in the taxonomies where it has no term.
     *
     * It never replaces a term that a person chose. It is for a translation that was written before the translations of its terms.
     *
     * @return bool Whether it assigned at least one term.
     */
    public function copyMissingTerms(WP_Post $from, WP_Post $to, string $code): bool;

    /**
     * Add a term in a language, and link it to its translations when the arguments say so.
     *
     * The arguments are the ones of `wp_insert_term()`, and `translations` (a term id by language code).
     * The plugin makes the slug unique in its own way, so two languages can have the same name.
     *
     * @param array<string, mixed> $args
     *
     * @return int|\WP_Error The id of the new term.
     */
    public function insertTerm(string $name, string $taxonomy, string $code, array $args = []): int|\WP_Error;

    /**
     * Copy to a translation what the plugin copies from the source term: the meta that the plugin is set to copy.
     *
     * Call it after the term has its language and its link.
     */
    public function copyTerm(WP_Term $from, WP_Term $to, string $code): void;
}
