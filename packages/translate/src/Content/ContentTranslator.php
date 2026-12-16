<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use Studiometa\Foehn\Contracts\Multilingual;
use Studiometa\Foehn\Contracts\MultilingualWriter;
use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Exceptions\IncompleteException;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Exceptions\UnavailableException;
use WP_Error;
use WP_Post;

/**
 * Translates one post into one language, and keeps the translation as a draft.
 *
 * The translations of a post are found in any status, so a run finds its own drafts. A new translation has
 * the status of {@see TranslationConfig::$postStatus}, the post type and the author of its source, and the
 * translation of the parent when there is one. Føhn stores three meta on it ({@see ContentMeta}).
 *
 * A translation is updated only while it is as Føhn wrote it. When a person changed it, or wrote it, it is
 * "edited" and Føhn leaves it alone, even when the source changed since.
 */
final readonly class ContentTranslator
{
    public function __construct(
        private TranslationConfig $config,
        private Multilingual $multilingual,
        private ?MultilingualWriter $writer,
        private PostContent $content,
    ) {}

    /**
     * The state of the translation of a post in a language.
     */
    public function status(WP_Post $source, string $code): Status
    {
        $id = $this->multilingual->allTranslations($source)[$code] ?? null;
        $translation = $id !== null ? get_post($id) : null;

        if ($translation === null) {
            return Status::Untranslated;
        }

        $written = (string) get_post_meta($translation->ID, ContentMeta::DIGEST, true);
        $current = ContentMeta::digest(
            $translation->post_title,
            $translation->post_content,
            $translation->post_excerpt,
        );

        // No digest: a person wrote the translation. A different digest: a person changed it.
        if ($written === '' || $written !== $current) {
            return Status::Edited;
        }

        $sourceDigest = (string) get_post_meta($translation->ID, ContentMeta::SOURCE_DIGEST, true);

        return $sourceDigest === self::sourceDigest($source) ? Status::Translated : Status::Outdated;
    }

    /**
     * Create or update the translation of a post.
     *
     * @throws UnavailableException When the multilingual plugin cannot write translations.
     * @throws IncompleteException When the time budget ends or the memory lacks a text and there is no translator.
     * @throws TranslatorException When the translator or WordPress fails.
     */
    public function translate(WP_Post $source, TargetLanguage $language, SegmentTranslator $segments): Outcome
    {
        $writer = $this->writer ?? throw new UnavailableException(
            'Translating content needs Polylang. The active multilingual plugin cannot write translations.',
        );

        $status = $this->status($source, $language->code);

        if ($status === Status::Translated) {
            return Outcome::UpToDate;
        }

        if ($status === Status::Edited) {
            return Outcome::Edited;
        }

        $fields = $this->content->translate(
            $source->post_title,
            $source->post_content,
            $source->post_excerpt,
            $segments,
        );
        $translations = $this->multilingual->allTranslations($source);
        $existing = $translations[$language->code] ?? null;
        $postarr = [
            'post_title' => wp_slash($fields['title']),
            'post_content' => wp_slash($fields['content']),
            'post_excerpt' => wp_slash($fields['excerpt']),
        ];

        $id = $existing !== null
            ? wp_update_post(['ID' => $existing] + $postarr, true)
            : wp_insert_post(
                $postarr
                + [
                    'post_type' => $source->post_type,
                    'post_status' => $this->config->postStatus,
                    'post_author' => (int) $source->post_author,
                    'post_parent' => $this->parent($source, $language->code),
                    'menu_order' => $source->menu_order,
                ],
                true,
            );

        if ($id instanceof WP_Error) {
            throw new TranslatorException(sprintf(
                'WordPress did not save the translation of post %d into "%s": %s',
                $source->ID,
                $language->code,
                $id->get_error_message(),
            ));
        }

        $saved = get_post($id) ?? throw new TranslatorException(sprintf(
            'The translation %d of post %d is not readable.',
            $id,
            $source->ID,
        ));

        if ($existing === null) {
            $writer->setLanguage($saved, $language->code);
            $writer->linkTranslations([...$translations, $language->code => $id], 'post');
        }

        // The digest is of the post as WordPress stored it, which can differ from what was given to it.
        update_post_meta($id, ContentMeta::SOURCE_DIGEST, self::sourceDigest($source));
        update_post_meta(
            $id,
            ContentMeta::DIGEST,
            ContentMeta::digest($saved->post_title, $saved->post_content, $saved->post_excerpt),
        );
        update_post_meta($id, ContentMeta::AI_TRANSLATED, '1');

        return $existing === null ? Outcome::Created : Outcome::Updated;
    }

    public static function sourceDigest(WP_Post $source): string
    {
        return ContentMeta::digest($source->post_title, $source->post_content, $source->post_excerpt);
    }

    /**
     * The id of the translation of the parent of a post, or 0.
     */
    private function parent(WP_Post $source, string $code): int
    {
        $parent = $source->post_parent > 0 ? get_post($source->post_parent) : null;

        return $parent === null ? 0 : $this->multilingual->allTranslations($parent)[$code] ?? 0;
    }
}
