<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

/**
 * The meta keys of a machine translation of a post or of a term.
 *
 * The source digest is the digest of the source post when it was translated. The digest is the digest
 * of the translation as Føhn wrote it: a translation whose current digest differs was edited by a person.
 * Polylang copies and synchronizes some meta of a post to its translations, so the keys are taken out
 * of its list: a copy would give a translation the digests of its source.
 */
final class ContentMeta
{
    public const string SOURCE_DIGEST = '_foehn_translate_source_digest';

    public const string DIGEST = '_foehn_translate_digest';

    public const string AI_TRANSLATED = '_foehn_translate_ai_translated';

    /**
     * The keys of the translated fields that are in the digest, as JSON. A translation that was written before
     * Føhn translated fields has no such meta: its digest is the digest of its title, content and excerpt.
     */
    public const string FIELDS = '_foehn_translate_fields';

    /**
     * The digest of the translation when a person approved it as it was. A translation is "reviewed" while its
     * digest is this one. A new run of Føhn deletes the key.
     */
    public const string REVIEWED = '_foehn_translate_reviewed';

    /**
     * The review state of the translation ({@see Review}), kept up to date so that a list table filters on it
     * with one meta query, without the digest of each row.
     */
    public const string REVIEW = '_foehn_translate_review';

    /**
     * The memory keys of the source segments that Føhn translated, as JSON: a list for each field. A person edits
     * a translation, and the source may change before Føhn reads the edit: the keys say which text each segment
     * of the translation is the translation of ({@see Harvest}).
     */
    public const string SEGMENTS = '_foehn_translate_segments';

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return [
            self::SOURCE_DIGEST,
            self::DIGEST,
            self::AI_TRANSLATED,
            self::FIELDS,
            self::REVIEWED,
            self::REVIEW,
            self::SEGMENTS,
        ];
    }

    /**
     * The digest of the text of a post: its title, its content, its excerpt and its translated fields.
     *
     * With no field, the digest is the one that Føhn wrote before it translated fields.
     *
     * @param array<string, mixed> $fields The value of each translated field, by meta key.
     */
    public static function digest(string $title, string $content, string $excerpt, array $fields = []): string
    {
        $digest = sha1($title . "\0" . $content . "\0" . $excerpt);

        if ($fields === []) {
            return $digest;
        }

        ksort($fields);

        return sha1($digest . "\0" . serialize($fields));
    }

    /**
     * Keep the keys out of the meta that Polylang copies or synchronizes.
     *
     * @param array<array-key, string> $keys
     *
     * @return list<string>
     */
    public function excludeFromPolylang(array $keys): array
    {
        return array_values(array_diff($keys, self::keys()));
    }

    /**
     * Keep the keys out of the term meta that Polylang copies when a term is translated, for the same reason.
     *
     * @param array<array-key, string> $keys
     *
     * @return list<string>
     */
    public function excludeFromPolylangTerms(array $keys): array
    {
        return array_values(array_diff($keys, self::keys()));
    }
}
