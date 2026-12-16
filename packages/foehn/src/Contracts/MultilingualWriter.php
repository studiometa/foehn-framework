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
}
