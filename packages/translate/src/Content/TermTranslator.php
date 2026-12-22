<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use Studiometa\Foehn\Contracts\Multilingual;
use Studiometa\Foehn\Contracts\MultilingualWriter;
use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Exceptions\IncompleteException;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Exceptions\UnavailableException;
use Studiometa\Foehn\Translate\Format;
use WP_Error;
use WP_Term;

/**
 * Translates one term into one language, and links the translation to its source.
 *
 * Føhn writes the translation with Polylang: the name and the description are translated, the slug comes from
 * the translated name (Polylang makes it unique, as it does for a person), and the parent is the translation of
 * the parent of the source. Polylang then copies the term meta that it is set to copy, and Føhn translates the
 * term meta that `wpml-config.xml` marks "translate" ({@see PostFields}). Føhn stores meta on it too ({@see ContentMeta}).
 *
 * A translation is updated only while it is as Føhn wrote it. When a person changed it, or wrote it, it is
 * "edited" and Føhn leaves it alone, even when the source changed since.
 */
final readonly class TermTranslator
{
    private PostFields $fields;

    public function __construct(
        private Multilingual $multilingual,
        private ?MultilingualWriter $writer,
        ?PostFields $fields = null,
    ) {
        $this->fields = $fields ?? new PostFields(type: 'term');
    }

    /**
     * The state of the translation of a term in a language.
     */
    public function status(WP_Term $source, string $code): Status
    {
        $translation = $this->translation($source, $code);

        if ($translation === null) {
            return Status::Untranslated;
        }

        $written = (string) get_term_meta($translation->term_id, ContentMeta::DIGEST, true);
        $current = $this->currentDigest($translation);

        // No digest: Føhn never wrote the translation. A different digest: a person changed it.
        if ($written === '') {
            return Status::Unmanaged;
        }

        if ($written !== $current) {
            return Status::Edited;
        }

        $sourceDigest = (string) get_term_meta($translation->term_id, ContentMeta::SOURCE_DIGEST, true);

        return $sourceDigest === $this->digestOf($source) ? Status::Translated : Status::Outdated;
    }

    /**
     * The review state of a translation, or null when Føhn did not translate it.
     */
    public function review(WP_Term $translation, WP_Term $source): ?Review
    {
        $id = $translation->term_id;

        if ((string) get_term_meta($id, ContentMeta::AI_TRANSLATED, true) === '') {
            return null;
        }

        $written = (string) get_term_meta($id, ContentMeta::DIGEST, true);
        $current = $this->currentDigest($translation);
        $edited = $written === '' || $written !== $current;
        $outdated = (string) get_term_meta($id, ContentMeta::SOURCE_DIGEST, true) !== $this->digestOf($source);
        $reviewed = !$edited && (string) get_term_meta($id, ContentMeta::REVIEWED, true) === $current;

        return Review::of($edited, $outdated, $reviewed);
    }

    /**
     * Store the review state of a translation.
     */
    public function refresh(WP_Term $translation, WP_Term $source): ?Review
    {
        $review = $this->review($translation, $source);

        if ($review !== null) {
            update_term_meta($translation->term_id, ContentMeta::REVIEW, $review->value);
        }

        return $review;
    }

    /**
     * Mark a translation as reviewed. See {@see ContentTranslator::approve()}.
     *
     * @return bool False when the translation has nothing to approve.
     */
    public function approve(WP_Term $translation, WP_Term $source, ?Harvest $harvest = null): bool
    {
        $id = $translation->term_id;
        $review = $this->review($translation, $source);

        if ($review !== Review::Machine && $review !== Review::EditedOutdated) {
            return false;
        }

        $approved = $review === Review::Machine;

        update_term_meta(
            $id,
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
     * Create or update the translation of a term.
     *
     * @throws UnavailableException When the multilingual plugin cannot write translations.
     * @throws IncompleteException When the time budget ends or the memory lacks a text and there is no translator.
     * @throws TranslatorException When the translator or WordPress fails.
     */
    public function translate(
        WP_Term $source,
        TargetLanguage $language,
        SegmentTranslator $segments,
        bool $retranslate = false,
    ): Outcome {
        $writer = $this->writer ?? throw new UnavailableException(
            'Translating terms needs Polylang. The active multilingual plugin cannot write translations.',
        );

        $status = $this->status($source, $language->code);

        if ($status === Status::Translated) {
            return Outcome::UpToDate;
        }

        if ($status->isHuman()) {
            // Only a translation that Føhn wrote and a person changed can be translated again. Føhn never
            // overwrites a translation that it did not write (unmanaged).
            $again = $retranslate && $status === Status::Edited;

            // What a person wrote teaches the memory, so the next translation of the same texts keeps it.
            $edited = $this->translation($source, $language->code);

            if ($status->learnsFrom() && $edited !== null && ($again || $this->review($edited, $source) !== null)) {
                $this->learn($source, $edited, $segments->harvest);
            }

            if (!$again) {
                return Outcome::leftAlone($status);
            }
        }

        [$name, $description] = $this->texts($source, $segments);
        $translations = $this->multilingual->allTranslations($source);
        $existing = $translations[$language->code] ?? null;
        // The fields that the translation owns are translated when it is created, and never after.
        $meta = $this->fields->translate($source, $segments, $existing === null);
        $parent = $this->parent($source, $language->code);

        $id = $existing !== null
            ? $this->update($existing, $source->taxonomy, $name, $description, $parent)
            : $writer->insertTerm(wp_slash($name), $source->taxonomy, $language->code, [
                'description' => wp_slash($description),
                'parent' => $parent,
                'translations' => $translations,
            ]);

        if ($id instanceof WP_Error) {
            throw new TranslatorException(sprintf(
                'WordPress did not save the translation of term %d into "%s": %s',
                $source->term_id,
                $language->code,
                $id->get_error_message(),
            ));
        }

        $saved = $this->read($id) ?? throw new TranslatorException(sprintf(
            'The translation %d of term %d is not readable.',
            $id,
            $source->term_id,
        ));

        // What Polylang copies when a person adds a translation, then the fields that Føhn translates over it.
        // Polylang copies the fields that are copied once or translated again: the owned ones are put back.
        $owned = $this->fields->owned($source);
        $kept = $existing === null ? [] : $this->fields->snapshot($id, $owned);
        $writer->copyTerm($source, $saved, $language->code);
        $this->fields->restore($id, $kept, $existing === null ? [] : $owned);

        foreach ($meta as $key => $value) {
            update_term_meta($id, $key, wp_slash($value));
        }

        $this->copyReferences($source->term_id, $id);

        // The digests do not have the owned fields: a change of one is not a change of the translation.
        $names = array_values(array_diff(array_keys($meta), $owned));

        // @mago-expect analysis:possibly-invalid-argument
        delete_term_meta($id, ContentMeta::FIELDS);

        if ($names !== []) {
            update_term_meta($id, ContentMeta::FIELDS, wp_slash((string) wp_json_encode($names)));
        }

        // The segments that were translated, so that a later edit of a person is paired with the right texts.
        update_term_meta(
            $id,
            ContentMeta::SEGMENTS,
            wp_slash((string) wp_json_encode($this->segmentKeys($source, $names))),
        );
        // The digest is of the term as WordPress stored it, which can differ from what was given to it.
        update_term_meta($id, ContentMeta::SOURCE_DIGEST, $this->digestOf($source));
        update_term_meta(
            $id,
            ContentMeta::DIGEST,
            ContentMeta::digest($saved->name, $saved->description, '', $this->fields->values($id, $names)),
        );
        update_term_meta($id, ContentMeta::AI_TRANSLATED, '1');
        // A new translation of the text is not the text that a person approved.
        // @mago-expect analysis:possibly-invalid-argument
        delete_term_meta($id, ContentMeta::REVIEWED);
        update_term_meta($id, ContentMeta::REVIEW, Review::Machine->value);

        return $existing === null ? Outcome::Created : Outcome::Updated;
    }

    /**
     * Teach the memory what a person wrote in a translation: the segments of its name, its description and its
     * translated meta, paired with the segments of the source.
     */
    public function learn(WP_Term $source, WP_Term $translation, Harvest $harvest, bool $approved = false): int
    {
        $stored = ContentTranslator::storedKeys((string) get_term_meta(
            $translation->term_id,
            ContentMeta::SEGMENTS,
            true,
        ));
        $label = sprintf('term %d', $translation->term_id);

        // A translation with no stored keys is paired by position, so the source must not have changed since.
        if (
            $stored === null
            && (string) get_term_meta($translation->term_id, ContentMeta::SOURCE_DIGEST, true) !== $this->digestOf(
                $source,
            )
        ) {
            $harvest->unaligned[] = $label;

            return 0;
        }

        $learned = 0;

        foreach (['name', 'description'] as $field) {
            $learned += $harvest->learn(
                $label . ' ' . $field,
                PostFields::segmentsOf($source->{$field}),
                PostFields::segmentsOf($translation->{$field}),
                $approved,
                $stored[$field] ?? null,
            );
        }

        $names = $this->writtenFields($translation->term_id);
        $meta = $this->fields->segments($source, $translation->term_id, $names);

        foreach ($this->fields->segments($source, $source->term_id, $names) as $key => $segments) {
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
     * The memory keys of the segments of a source term, by field: what a translation of it is made of.
     *
     * @param list<string> $names The keys of the translated fields.
     *
     * @return array<string, list<string>>
     */
    private function segmentKeys(WP_Term $source, array $names): array
    {
        $keys = [
            'name' => Harvest::keys(PostFields::segmentsOf($source->name)),
            'description' => Harvest::keys(PostFields::segmentsOf($source->description)),
        ];

        foreach ($this->fields->segments($source, $source->term_id, $names) as $name => $segments) {
            $keys['field:' . $name] = Harvest::keys($segments);
        }

        return $keys;
    }

    /**
     * ACF reads a field through its reference, the meta "_<key>". Polylang copies the term meta that it is set to
     * copy, but not their references, so `get_fields()` of the translation would not have the field.
     */
    private function copyReferences(int $from, int $to): void
    {
        foreach (array_keys((array) get_term_meta($to)) as $key) {
            $reference = get_term_meta($from, '_' . $key, true);

            if (is_string($reference) && str_starts_with($reference, 'field_')) {
                update_term_meta($to, '_' . $key, $reference);
            }
        }
    }

    private function update(int $id, string $taxonomy, string $name, string $description, int $parent): int|WP_Error
    {
        // @mago-expect analysis:possibly-invalid-argument
        $result = wp_update_term($id, $taxonomy, [
            'name' => wp_slash($name),
            'description' => wp_slash($description),
            'parent' => $parent,
        ]);

        return $result instanceof WP_Error ? $result : $id;
    }

    /**
     * The translated name and description of a term.
     *
     * @return array{string, string}
     */
    private function texts(WP_Term $source, SegmentTranslator $segments): array
    {
        /** @var list<array{Format, string}> $collected */
        $collected = [];
        $collect = static function (string $text, Format $format) use (&$collected): string {
            $collected[] = [$format, $text];

            return $text;
        };

        PostFields::leaf($source->name, $collect);
        PostFields::leaf($source->description, $collect);

        $found = $collected === [] ? [] : $segments->translate($collected);
        $lookup = static fn(string $text, Format $format): string => $found[$format->value][$text] ?? $text;

        return [PostFields::leaf($source->name, $lookup), PostFields::leaf($source->description, $lookup)];
    }

    /**
     * The digest of a source term, with the fields that Føhn translates.
     */
    private function digestOf(WP_Term $source): string
    {
        return ContentMeta::digest(
            $source->name,
            $source->description,
            '',
            $this->fields->values($source->term_id, $this->fields->tracked($source)),
        );
    }

    /**
     * The digest of a translation as it is now.
     */
    private function currentDigest(WP_Term $translation): string
    {
        return ContentMeta::digest(
            $translation->name,
            $translation->description,
            '',
            $this->fields->values($translation->term_id, $this->writtenFields($translation->term_id)),
        );
    }

    /**
     * The keys of the translated fields that the digest of a translation has.
     *
     * @return list<string>
     */
    private function writtenFields(int $id): array
    {
        $keys = json_decode((string) get_term_meta($id, ContentMeta::FIELDS, true), true);

        return is_array($keys) ? array_values(array_map(strval(...), $keys)) : [];
    }

    private function translation(WP_Term $source, string $code): ?WP_Term
    {
        $id = $this->multilingual->allTranslations($source)[$code] ?? null;

        return $id !== null ? $this->read($id, $source->taxonomy) : null;
    }

    private function read(int $id, string $taxonomy = ''): ?WP_Term
    {
        $term = get_term($id, $taxonomy);

        return $term instanceof WP_Term ? $term : null;
    }

    /**
     * The id of the translation of the parent of a term, or 0.
     */
    private function parent(WP_Term $source, string $code): int
    {
        $parent = $source->parent > 0 ? $this->read($source->parent, $source->taxonomy) : null;

        return $parent === null ? 0 : $this->multilingual->allTranslations($parent)[$code] ?? 0;
    }
}
