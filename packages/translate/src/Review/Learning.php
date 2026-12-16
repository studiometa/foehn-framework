<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Review;

use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Content\BlockSegmenter;
use Studiometa\Foehn\Translate\Content\ContentTranslator;
use Studiometa\Foehn\Translate\Content\FoehnBlocks;
use Studiometa\Foehn\Translate\Content\Harvest;
use Studiometa\Foehn\Translate\Content\PostContent;
use Studiometa\Foehn\Translate\Content\PostFields;
use Studiometa\Foehn\Translate\Content\TermTranslator;
use Studiometa\Foehn\Translate\Wpml\DeclaredFields;
use WP_Term;

use function Studiometa\Foehn\multilingual;

/**
 * Teaches the translation memory what a person wrote in a translation of Føhn, when the translation is saved.
 *
 * It reads the translation that is saved and its source, and it learns from them ({@see Harvest}). It does nothing
 * for a language that TranslationConfig does not have.
 */
final readonly class Learning
{
    public function __construct(
        private TranslationConfig $config,
        private ?FoehnBlocks $blocks = null,
        private ?DeclaredFields $declared = null,
    ) {}

    /**
     * Learn from a post translation.
     */
    public function post(int $id): void
    {
        $multilingual = multilingual();
        $translation = get_post($id);
        $sourceId =
            $multilingual !== null && $translation !== null
                ? $multilingual->allTranslations($translation)[$this->config->source] ?? null
                : null;
        $source = $sourceId !== null && $sourceId !== $id ? get_post($sourceId) : null;
        $harvest =
            $multilingual !== null && $translation !== null
                ? Harvest::forLanguage($this->config, $multilingual->language($translation))
                : null;

        if ($multilingual === null || $translation === null || $source === null || $harvest === null) {
            return;
        }

        // The segments of a post have the translatable attributes of the blocks, as when Føhn translated it.
        new ContentTranslator(
            $this->config,
            $multilingual,
            null,
            new PostContent(
                new BlockSegmenter(
                    $this->blocks !== null ? $this->blocks->translatable(...) : static fn(): array => [],
                ),
            ),
            PostFields::ofPosts($this->declared),
        )->learn($source, $translation, $harvest);
    }

    /**
     * Learn from a term translation.
     */
    public function term(int $id): void
    {
        $multilingual = multilingual();
        $translation = get_term($id);
        $translation = $translation instanceof WP_Term ? $translation : null;
        $sourceId =
            $multilingual !== null && $translation !== null
                ? $multilingual->allTranslations($translation)[$this->config->source] ?? null
                : null;
        $source =
            $sourceId !== null && $sourceId !== $id && $translation !== null
                ? get_term($sourceId, $translation->taxonomy)
                : null;
        $harvest =
            $multilingual !== null && $translation !== null
                ? Harvest::forLanguage($this->config, $multilingual->language($translation))
                : null;

        if ($multilingual === null || $translation === null || !$source instanceof WP_Term || $harvest === null) {
            return;
        }

        new TermTranslator($multilingual, null, PostFields::ofTerms($this->declared))->learn(
            $source,
            $translation,
            $harvest,
        );
    }
}
