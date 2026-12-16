<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Contracts;

use WP_Post;
use WP_Term;

/**
 * What Føhn asks a multilingual plugin to write: the language of a post or a term, and
 * the link between its translations.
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
}
