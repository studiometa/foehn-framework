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
 * translation of the parent when there is one. Polylang then copies what it copies when a person adds a translation
 * (the terms, the featured image, the page template, the date and the meta it is set to copy), and Føhn translates the
 * meta that `wpml-config.xml` marks "translate" ({@see PostFields}). Føhn stores meta on it too ({@see ContentMeta}).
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
        private PostFields $fields = new PostFields(),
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
        $current = $this->currentDigest($translation);

        // No digest: Føhn never wrote the translation. A different digest: a person changed it.
        if ($written === '') {
            return Status::Unmanaged;
        }

        if ($written !== $current) {
            return Status::Edited;
        }

        $sourceDigest = (string) get_post_meta($translation->ID, ContentMeta::SOURCE_DIGEST, true);

        return $sourceDigest === $this->digestOf($source) ? Status::Translated : Status::Outdated;
    }

    /**
     * The review state of a translation, or null when Føhn did not translate it.
     */
    public function review(WP_Post $translation, WP_Post $source): ?Review
    {
        if ((string) get_post_meta($translation->ID, ContentMeta::AI_TRANSLATED, true) === '') {
            return null;
        }

        $written = (string) get_post_meta($translation->ID, ContentMeta::DIGEST, true);
        $current = $this->currentDigest($translation);
        $edited = $written === '' || $written !== $current;
        $outdated = (string) get_post_meta($translation->ID, ContentMeta::SOURCE_DIGEST, true) !== $this->digestOf(
            $source,
        );
        $reviewed = !$edited && (string) get_post_meta($translation->ID, ContentMeta::REVIEWED, true) === $current;

        return Review::of($edited, $outdated, $reviewed);
    }

    /**
     * Store the review state of a translation, so that a list table can filter on it.
     */
    public function refresh(WP_Post $translation, WP_Post $source): ?Review
    {
        $review = $this->review($translation, $source);

        if ($review !== null) {
            update_post_meta($translation->ID, ContentMeta::REVIEW, $review->value);
        }

        return $review;
    }

    /**
     * Mark a translation as reviewed.
     *
     * A machine translation is approved as it is. A translation that a person changed and whose source changed
     * since is "checked": it keeps the change of the person, and it is not outdated any more. With a harvest,
     * the memory learns the text that the person approved or changed.
     *
     * @return bool False when the translation has nothing to approve.
     */
    public function approve(WP_Post $translation, WP_Post $source, ?Harvest $harvest = null): bool
    {
        $review = $this->review($translation, $source);

        if ($review !== Review::Machine && $review !== Review::EditedOutdated) {
            return false;
        }

        $approved = $review === Review::Machine;

        update_post_meta(
            $translation->ID,
            $approved ? ContentMeta::REVIEWED : ContentMeta::SOURCE_DIGEST,
            $approved ? $this->currentDigest($translation) : $this->digestOf($source),
        );

        // The segments that a person approved or changed are human entries of the memory.
        if ($harvest !== null) {
            $this->learn($source, $translation, $harvest, $approved);
        }

        $this->refresh($translation, $source);

        return true;
    }

    /**
     * Create or update the translation of a post.
     *
     * @throws UnavailableException When the multilingual plugin cannot write translations.
     * @throws IncompleteException When the time budget ends or the memory lacks a text and there is no translator.
     * @throws TranslatorException When the translator or WordPress fails.
     */
    public function translate(
        WP_Post $source,
        TargetLanguage $language,
        SegmentTranslator $segments,
        bool $retranslate = false,
    ): Outcome {
        $writer = $this->writer ?? throw new UnavailableException(
            'Translating content needs Polylang. The active multilingual plugin cannot write translations.',
        );

        $status = $this->status($source, $language->code);
        $savedId = $this->multilingual->allTranslations($source)[$language->code] ?? null;
        $saved = $savedId !== null ? get_post($savedId) : null;

        // Only a translation that Føhn wrote and a person changed can be translated again. Føhn never overwrites
        // a translation that it did not write (unmanaged).
        $again = $retranslate && $status === Status::Edited;

        if ($status->learnsFrom() && $saved !== null) {
            $this->learnEdit($source, $saved, $segments->harvest, $again);
        }

        if (($status === Status::Translated || $status->isHuman()) && !$again) {
            // A translation that was written before the translations of its terms has none: give it the terms that exist now.
            if ($saved !== null && $writer->copyMissingTerms($source, $saved, $language->code)) {
                return Outcome::Completed;
            }

            return $status->isHuman() ? Outcome::leftAlone($status) : Outcome::UpToDate;
        }

        $fields = $this->content->translate(
            PostTitle::text($source, $source),
            $source->post_content,
            $source->post_excerpt,
            $segments,
        );
        $fields['title'] = PostTitle::of($source, $fields['title']);

        $translations = $this->multilingual->allTranslations($source);
        $existing = $translations[$language->code] ?? null;
        // The fields that the translation owns are translated when it is created, and never after.
        $meta = $this->fields->translate($source, $segments, $existing === null);
        $postarr = [
            'post_title' => wp_slash($fields['title']),
            'post_content' => wp_slash($fields['content']),
            'post_excerpt' => wp_slash($fields['excerpt']),
        ];

        $current = $existing !== null ? get_post($existing) : null;
        $parent = (int) ($current->post_parent ?? $this->parent($source, $language->code));
        // A password protects the content in each language.
        $postarr['post_password'] = wp_slash($source->post_password);

        $slug = PostSlug::for($current, $fields['title'], $source->post_type, $language->code, $parent);

        if ($slug !== null) {
            $postarr['post_name'] = $slug;
        }

        $id = $existing !== null
            ? wp_update_post(['ID' => $existing] + $postarr, true)
            : wp_insert_post(
                $postarr
                + [
                    'post_type' => $source->post_type,
                    'post_status' => $this->config->statusFor($source->post_status),
                    'post_date' => $source->post_date,
                    'post_date_gmt' => $source->post_date_gmt,
                    'post_author' => (int) $source->post_author,
                    'post_parent' => $parent,
                    'menu_order' => $source->menu_order,
                    'comment_status' => $source->comment_status,
                    'ping_status' => $source->ping_status,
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

        // What Polylang copies when a person adds a translation, then the fields that Føhn translates over it.
        // Polylang copies the fields that are copied once or translated again: the owned ones are put back.
        $owned = $existing === null ? [] : $this->fields->owned($source);
        $kept = $this->fields->snapshot($id, $owned);
        $writer->copyPost($source, $saved, $language->code);
        $this->fields->restore($id, $kept, $owned);

        foreach ($meta as $key => $value) {
            update_post_meta($id, $key, wp_slash($value));
        }

        $this->fields->copyReferences($source, $id, $language->code, array_keys($meta), $existing === null);

        // The digests have each field that the translation does not own, also a field that is empty or that the
        // engine did not change. So a person who fills in or changes one of them makes the translation "edited".
        $names = $this->fields->tracked($source);

        delete_post_meta($id, ContentMeta::FIELDS);

        if ($names !== []) {
            update_post_meta($id, ContentMeta::FIELDS, wp_slash((string) wp_json_encode($names)));
        }

        // The segments that were translated, so that a later edit of a person is paired with the right texts.
        update_post_meta(
            $id,
            ContentMeta::SEGMENTS,
            wp_slash((string) wp_json_encode($this->segmentKeys($source, $names))),
        );
        // The digest is of the post as WordPress stored it, which can differ from what was given to it.
        update_post_meta($id, ContentMeta::SOURCE_DIGEST, $this->digestOf($source));
        update_post_meta(
            $id,
            ContentMeta::DIGEST,
            ContentMeta::digest(
                $saved->post_title,
                $saved->post_content,
                $saved->post_excerpt,
                $this->fields->values($id, $names),
            ),
        );
        update_post_meta($id, ContentMeta::AI_TRANSLATED, '1');
        // A new translation of the text is not the text that a person approved.
        delete_post_meta($id, ContentMeta::REVIEWED);
        update_post_meta($id, ContentMeta::REVIEW, Review::Machine->value);

        return $existing === null ? Outcome::Created : Outcome::Updated;
    }

    /**
     * What a person wrote teaches the memory, so the next translation of the same texts keeps it. A translation that
     * a person wrote is not read, unless a person asks for it to be translated again.
     */
    private function learnEdit(WP_Post $source, WP_Post $translation, Harvest $harvest, bool $retranslate): void
    {
        if ($retranslate || $this->review($translation, $source) !== null) {
            $this->learn($source, $translation, $harvest);
        }
    }

    /**
     * Teach the memory what a person wrote in a translation: the segments of its title, its content, its excerpt
     * and its translated fields, paired with the segments of the source.
     */
    public function learn(WP_Post $source, WP_Post $translation, Harvest $harvest, bool $approved = false): int
    {
        $stored = self::storedKeys((string) get_post_meta($translation->ID, ContentMeta::SEGMENTS, true));
        $names = $this->writtenFields($translation->ID);
        $label = sprintf('post %d', $translation->ID);

        // A translation with no stored keys is paired by position, so the source must not have changed since.
        if (
            $stored === null
            && (string) get_post_meta($translation->ID, ContentMeta::SOURCE_DIGEST, true) !== $this->digestOf($source)
        ) {
            $harvest->unaligned[] = $label;

            return 0;
        }

        $from = $this->content->segments(
            PostTitle::text($source, $source),
            $source->post_content,
            $source->post_excerpt,
        );
        $to = $this->content->segments(
            PostTitle::text($source, $translation),
            $translation->post_content,
            $translation->post_excerpt,
        );
        $learned = 0;

        foreach ($from as $field => $segments) {
            $learned += $harvest->learn(
                $label . ' ' . $field,
                $segments,
                $to[$field],
                $approved,
                $stored[$field] ?? null,
            );
        }

        $meta = $this->fields->segments($source, $translation->ID, $names);

        foreach ($this->fields->segments($source, $source->ID, $names) as $key => $segments) {
            $learned += $harvest->learn(
                sprintf('%s field %s', $label, $key),
                $segments,
                $meta[$key] ?? [],
                $approved,
                $stored['field:' . $key] ?? null,
            );
        }

        return $learned;
    }

    /**
     * The memory keys of the segments of a source post, by field: what a translation of it is made of.
     *
     * @param list<string> $names The keys of the translated fields.
     *
     * @return array<string, list<string>>
     */
    private function segmentKeys(WP_Post $source, array $names): array
    {
        $keys = [];

        foreach ($this->content->segments(
            PostTitle::text($source, $source),
            $source->post_content,
            $source->post_excerpt,
        ) as $field => $segments) {
            $keys[$field] = Harvest::keys($segments);
        }

        foreach ($this->fields->segments($source, $source->ID, $names) as $name => $segments) {
            $keys['field:' . $name] = Harvest::keys($segments);
        }

        return $keys;
    }

    /**
     * The keys that {@see self::segmentKeys()} stored, or null when there are none.
     *
     * @return array<string, list<string>>|null
     */
    public static function storedKeys(string $json): ?array
    {
        $keys = json_decode($json, true);

        /** @var array<string, list<string>>|null */
        return is_array($keys) ? $keys : null;
    }

    /**
     * The digest of a source post, with or without its translated fields.
     *
     * @param array<string, mixed> $fields
     */
    public static function sourceDigest(WP_Post $source, array $fields = []): string
    {
        return ContentMeta::digest($source->post_title, $source->post_content, $source->post_excerpt, $fields);
    }

    /**
     * The digest of a source post, with the fields that Føhn translates.
     */
    private function digestOf(WP_Post $source): string
    {
        return self::sourceDigest($source, $this->fields->values($source->ID, $this->fields->tracked($source)));
    }

    /**
     * The digest of a translation as it is now.
     */
    private function currentDigest(WP_Post $translation): string
    {
        return ContentMeta::digest(
            $translation->post_title,
            $translation->post_content,
            $translation->post_excerpt,
            $this->fields->values($translation->ID, $this->writtenFields($translation->ID)),
        );
    }

    /**
     * The keys of the translated fields that the digest of a translation has.
     *
     * @return list<string>
     */
    private function writtenFields(int $id): array
    {
        $keys = json_decode((string) get_post_meta($id, ContentMeta::FIELDS, true), true);

        return is_array($keys) ? array_values(array_map(strval(...), $keys)) : [];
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
