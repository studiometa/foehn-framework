<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Review;

use Studiometa\Foehn\Contracts\Multilingual;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Content\BlockSegmenter;
use Studiometa\Foehn\Translate\Content\ContentMeta;
use Studiometa\Foehn\Translate\Content\ContentTranslator;
use Studiometa\Foehn\Translate\Content\FoehnBlocks;
use Studiometa\Foehn\Translate\Content\Harvest;
use Studiometa\Foehn\Translate\Content\PostContent;
use Studiometa\Foehn\Translate\Content\PostFields;
use Studiometa\Foehn\Translate\Content\Review;
use Studiometa\Foehn\Translate\Content\TermTranslator;
use Studiometa\Foehn\Translate\Wpml\DeclaredFields;
use WP_Post;
use WP_Term;

use function Studiometa\Foehn\multilingual;

/**
 * The review of the posts and the terms that Føhn translated.
 *
 * A person reviews the translations of a site after a run: the admin shows their {@see Review} state, and
 * "Mark as reviewed" approves a machine translation as it is. The state is stored in the meta
 * {@see ContentMeta::REVIEW}, so that a list table filters on it with one meta query. The hooks of
 * {@see ReviewAdmin} keep it up to date when a person saves a translation or its source. A translation that
 * has no stored state (it is older than the review) is read once and stored.
 *
 * A theme asks {@see self::isMachineTranslation()}, or uses the Twig function and test of {@see ReviewExtension}.
 */
final readonly class Reviews
{
    public function __construct(
        private TranslationConfig $config,
        private ?FoehnBlocks $blocks = null,
        private ?DeclaredFields $declared = null,
    ) {}

    /**
     * The review state of a post, or null when Føhn did not translate it.
     */
    public function post(int $id): ?Review
    {
        return (
            $this->stored((string) get_post_meta($id, ContentMeta::REVIEW, true))
            ?? ((string) get_post_meta($id, ContentMeta::AI_TRANSLATED, true) === '' ? null : $this->refreshPost($id))
        );
    }

    /**
     * The review state of a term, or null when Føhn did not translate it.
     */
    public function term(int $id): ?Review
    {
        return (
            $this->stored((string) get_term_meta($id, ContentMeta::REVIEW, true))
            ?? ((string) get_term_meta($id, ContentMeta::AI_TRANSLATED, true) === '' ? null : $this->refreshTerm($id))
        );
    }

    /**
     * Read the state of a translation again, and store it.
     */
    public function refreshPost(int $id): ?Review
    {
        $translation = get_post($id);
        $multilingual = multilingual();

        if ($translation === null || $multilingual === null) {
            return null;
        }

        $source = $this->sourcePost($multilingual, $translation);

        return $source === null ? null : $this->posts($multilingual)->refresh($translation, $source);
    }

    /**
     * Read the state of a term translation again, and store it.
     */
    public function refreshTerm(int $id): ?Review
    {
        $multilingual = multilingual();
        $translation = $multilingual !== null ? $this->termObject($id) : null;

        if ($translation === null || $multilingual === null) {
            return null;
        }

        $source = $this->sourceTerm($multilingual, $translation);

        return $source === null
            ? null
            : new TermTranslator($multilingual, null, PostFields::ofTerms($this->declared))->refresh(
                $translation,
                $source,
            );
    }

    /**
     * Read the state again after a post was saved. A translation of Føhn is read, and the translations of Føhn of
     * a post in the source language are read, because the source may have changed.
     */
    public function refreshAroundPost(WP_Post $post): void
    {
        $multilingual = multilingual();

        if ($multilingual === null || !$multilingual->isTranslatedPostType($post->post_type)) {
            return;
        }

        if ((string) get_post_meta($post->ID, ContentMeta::AI_TRANSLATED, true) !== '') {
            if ($this->refreshPost($post->ID)?->hasEdit() === true) {
                new Learning($this->config, $this->blocks)->post($post->ID);
            }

            return;
        }

        if ($multilingual->language($post) !== $this->config->source) {
            return;
        }

        foreach ($multilingual->allTranslations($post) as $id) {
            if (!($id !== $post->ID && (string) get_post_meta($id, ContentMeta::AI_TRANSLATED, true) !== '')) {
                continue;
            }

            $this->refreshPost($id);
        }
    }

    /**
     * Read the state again after a term was saved. See {@see self::refreshAroundPost()}.
     */
    public function refreshAroundTerm(int $id, string $taxonomy): void
    {
        $multilingual = multilingual();
        $term = $multilingual !== null && $multilingual->isTranslatedTaxonomy($taxonomy)
            ? $this->termObject($id)
            : null;

        if ($multilingual === null || $term === null) {
            return;
        }

        if ((string) get_term_meta($id, ContentMeta::AI_TRANSLATED, true) !== '') {
            if ($this->refreshTerm($id)?->hasEdit() === true) {
                new Learning($this->config, $this->blocks)->term($id);
            }

            return;
        }

        if ($multilingual->language($term) !== $this->config->source) {
            return;
        }

        foreach ($multilingual->allTranslations($term) as $translation) {
            if (
                !($translation !== $id && (string) get_term_meta($translation, ContentMeta::AI_TRANSLATED, true) !== '')
            ) {
                continue;
            }

            $this->refreshTerm($translation);
        }
    }

    /**
     * Mark a post translation as reviewed. The memory learns the text that the person approved.
     *
     * @return bool False when there is nothing to approve: Føhn did not translate it, or a person already did the work.
     */
    public function approvePost(int $id): bool
    {
        $translation = get_post($id);
        $multilingual = multilingual();
        $source =
            $translation !== null && $multilingual !== null ? $this->sourcePost($multilingual, $translation) : null;

        return $translation !== null
        && $multilingual !== null
        && $source !== null
        && $this->posts($multilingual)->approve(
            $translation,
            $source,
            Harvest::forLanguage($this->config, $multilingual->language($translation)),
        );
    }

    /**
     * Mark a term translation as reviewed.
     *
     * @return bool False when there is nothing to approve.
     */
    public function approveTerm(int $id): bool
    {
        $multilingual = multilingual();
        $translation = $multilingual !== null ? $this->termObject($id) : null;
        $source =
            $translation !== null && $multilingual !== null ? $this->sourceTerm($multilingual, $translation) : null;

        return $translation !== null
        && $multilingual !== null
        && $source !== null
        && new TermTranslator($multilingual, null, PostFields::ofTerms($this->declared))->approve(
            $translation,
            $source,
            Harvest::forLanguage($this->config, $multilingual->language($translation)),
        );
    }

    /**
     * Whether a post is a translation of Føhn with the text of the machine: nobody changed it. It is not
     * approved yet, or its source changed since and the next run translates it again.
     *
     * @param object|int|null $post A post, a Timber post, an id, or null for the current post.
     */
    public function isMachineTranslation(object|int|null $post = null): bool
    {
        return $this->review($post)?->isMachine() ?? false;
    }

    /**
     * The review state of a post, or null when Føhn did not translate it.
     *
     * @param object|int|null $post A post, a Timber post, an id, or null for the current post.
     */
    public function review(object|int|null $post = null): ?Review
    {
        $id = match (true) {
            is_int($post) => $post,
            is_object($post) => (int) ($post->ID ?? 0),
            default => (int) (get_post()->ID ?? 0),
        };

        return $id > 0 ? $this->post($id) : null;
    }

    private function stored(string $value): ?Review
    {
        return $value === '' ? null : Review::tryFrom($value);
    }

    private function posts(Multilingual $multilingual): ContentTranslator
    {
        // The review does not translate, but it reads the segments of a translation to learn from it: they are
        // the segments of the translation, so a block has its translatable attributes.
        return new ContentTranslator(
            $this->config,
            $multilingual,
            null,
            new PostContent(
                new BlockSegmenter(
                    $this->blocks !== null ? $this->blocks->translatable(...) : static fn(): array => [],
                ),
            ),
            PostFields::ofPosts($this->declared),
        );
    }

    private function sourcePost(Multilingual $multilingual, WP_Post $translation): ?WP_Post
    {
        $id = $multilingual->allTranslations($translation)[$this->config->source] ?? null;

        return $id !== null && $id !== $translation->ID ? get_post($id) : null;
    }

    private function sourceTerm(Multilingual $multilingual, WP_Term $translation): ?WP_Term
    {
        $id = $multilingual->allTranslations($translation)[$this->config->source] ?? null;

        return $id !== null && $id !== $translation->term_id ? $this->termObject($id, $translation->taxonomy) : null;
    }

    private function termObject(int $id, string $taxonomy = ''): ?WP_Term
    {
        $term = get_term($id, $taxonomy);

        return $term instanceof WP_Term ? $term : null;
    }
}
