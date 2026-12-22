<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Translate\Wpml\DeclaredFields;
use Studiometa\Foehn\Translations\TranslationMode;
use WP_Post;
use WP_Term;

/**
 * The meta of a post that Føhn translates, and the meta that it copies.
 *
 * The keys to translate come from the declarations of the project: `#[AsPostMeta(translation: ...)]`
 * ({@see DeclaredFields}) and the ACF fields with a mode ({@see AcfFields}). Polylang is the fallback, for a field
 * that only a hand-written `wpml-config.xml` declares: it reads the file (`action="translate"`), the
 * `pll_post_metas_to_export` filter gives the keys and the sub keys of `<custom-fields-texts>`, and the
 * `pll_post_meta_encodings` filter gives the encoding of a key. A declaration wins over the file.
 *
 * A key with the mode "translate once" is translated when the translation is created, and then the translation
 * owns it: Føhn does not write it again, and its value is not in the digests, so that a change of the source or of
 * the translation does not change the status.
 *
 * The same class reads the meta of a term, with the filters `pll_term_metas_to_export` and `pll_term_meta_encodings`
 * (it is made with the type "term"). The ACF fields are the ones of posts only.
 *
 * A value is translated by its string leaves. When a key has sub keys, only these leaves are translated.
 * A value that is not a string, is numeric, is a URL, is an email or is empty is never translated.
 */
final readonly class PostFields
{
    /**
     * @param 'post'|'term' $type The kind of object whose meta is translated.
     */
    public function __construct(
        private AcfFields $acf = new AcfFields(),
        private string $type = 'post',
        private ?DeclaredFields $declared = null,
    ) {}

    /**
     * The fields of the posts, with the declarations of the project.
     */
    public static function ofPosts(?DeclaredFields $declared = null): self
    {
        return new self(declared: $declared);
    }

    /**
     * The fields of the terms, with the declarations of the project.
     */
    public static function ofTerms(?DeclaredFields $declared = null): self
    {
        return new self(type: 'term', declared: $declared);
    }

    /**
     * The keys to translate, with the paths of their texts (true is all of them) and their encoding.
     *
     * @return array<string, array{paths: true|array<array-key, mixed>, encoding: string, once: bool}>
     */
    public function rules(WP_Post|WP_Term $object): array
    {
        return new FieldRules($this->acf, $this->declared, $this->type)->all($object);
    }

    /**
     * The keys that the digests have: the keys to translate, without the ones that the translation owns.
     *
     * @return list<string>
     */
    public function tracked(WP_Post|WP_Term $object): array
    {
        return array_keys(array_filter($this->rules($object), static fn(array $rule): bool => !$rule['once']));
    }

    /**
     * The keys that the translation owns once it exists.
     *
     * @return list<string>
     */
    public function owned(WP_Post|WP_Term $object): array
    {
        $keys = array_keys(array_filter($this->rules($object), static fn(array $rule): bool => $rule['once']));
        $subtype = $object instanceof WP_Post ? $object->post_type : $object->taxonomy;

        // A field that is only copied once is owned too: Polylang copies it again each time, unless it is put back.
        foreach ($this->declared?->meta($this->type, $subtype) ?? [] as $key => $declaration) {
            if ($declaration->mode !== TranslationMode::CopyOnce) {
                continue;
            }

            $keys[] = $key;
        }

        // The structure of a repeater or of a flexible content that is owned, and the fields that are not in a row.
        foreach ($object instanceof WP_Post ? $this->acf->modes($object) : [] as $field) {
            if (!$field->mode->isOnce() || $field->row) {
                continue;
            }

            $keys[] = $field->key;
        }

        return array_values(array_unique($keys));
    }

    /**
     * The raw meta of some keys, to put it back after Polylang copied the source. See {@see OwnedMeta}.
     *
     * @param list<string> $keys
     *
     * @return array<string, mixed>
     */
    public function snapshot(int $id, array $keys): array
    {
        return new OwnedMeta($this->type)->snapshot($id, $keys);
    }

    /**
     * Put back the meta of {@see self::snapshot()}.
     *
     * @param array<string, mixed> $snapshot
     * @param list<string> $owned The keys that were put aside.
     */
    public function restore(int $id, array $snapshot, array $owned = []): void
    {
        new OwnedMeta($this->type)->restore($id, $snapshot, $owned);
    }

    /**
     * The values of some keys, without the empty ones.
     *
     * @param list<string> $keys
     *
     * @return array<string, mixed>
     */
    public function values(int $id, array $keys): array
    {
        $values = [];

        foreach ($keys as $key) {
            $value = $this->meta($id, $key);

            if ($value !== '' && $value !== [] && $value !== null) {
                $values[$key] = $value;
            }
        }

        ksort($values);

        return $values;
    }

    /**
     * Translate the meta of a post.
     *
     * @return array<string, mixed> The new value of each key that has a text to translate.
     */
    public function translate(WP_Post|WP_Term $source, SegmentTranslator $segments, bool $creating = true): array
    {
        $id = $source instanceof WP_Term ? $source->term_id : $source->ID;

        /** @var array<string, array{mixed, true|array<array-key, mixed>, string}> $fields */
        $fields = [];

        foreach ($this->rules($source) as $key => $rule) {
            // The translation owns this key: the text is translated once, when the translation is created.
            if ($rule['once'] && !$creating) {
                continue;
            }

            $value = self::decode($this->meta($id, $key), $rule['encoding']);

            if ($value !== null) {
                $fields[$key] = [$value, $rule['paths'], $rule['encoding']];
            }
        }

        /** @var list<array{Format, string}> $collected */
        $collected = [];
        $collect = static function (string $text, Format $format) use (&$collected): string {
            $collected[] = [$format, $text];

            return $text;
        };

        foreach ($fields as [$value, $paths]) {
            self::walk($value, $paths, $collect);
        }

        if ($collected === []) {
            return [];
        }

        $found = $segments->translate($collected);
        $lookup = static fn(string $text, Format $format): string => $found[$format->value][$text] ?? $text;
        $translated = [];

        foreach ($fields as $key => [$value, $paths, $encoding]) {
            $new = self::walk($value, $paths, $lookup);

            if ($new !== $value) {
                $translated[$key] = self::encode($new, $encoding);
            }
        }

        return $translated;
    }

    /**
     * The segments of the meta of an object, by key, in the order of {@see self::translate()}.
     *
     * @param WP_Post|WP_Term $source The source: its rules say what is translated.
     * @param int $id The id of the object to read: the source or a translation.
     * @param list<string> $keys The keys to read.
     *
     * @return array<string, list<array{Format, string}>>
     */
    public function segments(WP_Post|WP_Term $source, int $id, array $keys): array
    {
        $rules = $this->rules($source);
        $found = [];

        foreach ($keys as $key) {
            /** @var list<array{Format, string}> $collected */
            $collected = [];
            $rule = $rules[$key] ?? null;
            $value = $rule !== null ? self::decode($this->meta($id, $key), $rule['encoding']) : null;

            if ($rule !== null && $value !== null) {
                self::walk($value, $rule['paths'], static function (string $text, Format $format) use (
                    &$collected,
                ): string {
                    $collected[] = [$format, $text];

                    return $text;
                });
            }

            $found[$key] = $collected;
        }

        return $found;
    }

    /**
     * Copy the ACF references and the ACF fields that Polylang does not copy, see {@see AcfFields::copyReferences()}.
     *
     * @param positive-int $to
     * @param list<string> $translated The keys that were translated.
     */
    public function copyReferences(
        WP_Post $source,
        int $to,
        string $code,
        array $translated,
        bool $creating = true,
    ): void {
        $this->acf->copyReferences($source, $to, $code, $translated, $creating);
        $this->clearEmpty($source, $to, $translated, $creating);
    }

    /**
     * A field to translate that the engine did not change: Polylang does not copy it, so the value of the source is
     * copied here, and an old value is deleted when the source is empty. The ACF fields are done by
     * {@see AcfFields::copyReferences()}.
     *
     * @param positive-int $to
     * @param list<string> $translated
     * @param bool $creating A field to translate once is left alone when the translation exists.
     */
    private function clearEmpty(WP_Post $source, int $to, array $translated, bool $creating): void
    {
        $skip = [...$translated, ...$this->acf->keys($source)];
        $keys = array_keys($this->rules($source));

        if (!$creating) {
            $keys = array_diff(
                $keys,
                array_keys(array_filter($this->rules($source), static fn(array $rule): bool => $rule['once'])),
            );
        }

        foreach (array_diff(array_map(strval(...), $keys), $skip) as $key) {
            $value = get_post_meta($source->ID, $key, true);

            if ($value === '' || $value === [] || $value === null) {
                delete_post_meta($to, $key);

                continue;
            }

            update_post_meta($to, $key, wp_slash($value));
        }
    }

    private function meta(int $id, string $key): mixed
    {
        return $this->type === 'term' ? get_term_meta($id, $key, true) : get_post_meta($id, $key, true);
    }

    /**
     * Map the text leaves of a value.
     *
     * @param true|array<array-key, mixed> $paths
     * @param callable(string, Format): string $map
     */
    private static function walk(mixed $value, true|array $paths, callable $map): mixed
    {
        if (is_string($value)) {
            return $paths === true ? self::leaf($value, $map) : $value;
        }

        if (!is_array($value)) {
            return $value;
        }

        // A list of rows takes the sub keys on each of its rows.
        if ($paths === true || array_is_list($value)) {
            return array_map(static fn(mixed $child): mixed => self::walk($child, $paths, $map), $value);
        }

        foreach (array_intersect_key($value, $paths) as $key => $child) {
            $value[$key] = self::walk($child, is_array($paths[$key]) ? $paths[$key] : true, $map);
        }

        return $value;
    }

    /**
     * Map a text, in its form: HTML keeps its tags, plain text has no entity.
     *
     * @param callable(string, Format): string $map
     */
    public static function leaf(string $text, callable $map): string
    {
        if (!self::isTranslatable($text)) {
            return $text;
        }

        // HTML keeps its tags and its form. Plain text has no entity that the engine could not read.
        if (strip_tags($text) !== $text) {
            return HtmlForm::restore($text, $map(Entities::decode($text), Format::Html));
        }

        return $map(Entities::decode($text), Format::Text);
    }

    /**
     * The segments of a text: what {@see self::leaf()} gives to a translation.
     *
     * @return list<array{Format, string}>
     */
    public static function segmentsOf(string $text): array
    {
        /** @var list<array{Format, string}> $segments */
        $segments = [];

        self::leaf($text, static function (string $leaf, Format $format) use (&$segments): string {
            $segments[] = [$format, $leaf];

            return $leaf;
        });

        return $segments;
    }

    private static function isTranslatable(string $text): bool
    {
        $text = trim($text);

        return (
            $text !== ''
            && !is_numeric($text)
            && filter_var($text, FILTER_VALIDATE_EMAIL) === false
            && filter_var($text, FILTER_VALIDATE_URL) === false
            && preg_match('#^(?:[a-z][a-z0-9+.-]*:)?//\S*$#i', $text) !== 1
        );
    }

    /**
     * The value to walk, or null when the encoding is not known or the value is not what it says.
     */
    private static function decode(mixed $raw, string $encoding): mixed
    {
        if ($encoding === '') {
            return $raw === '' ? null : $raw;
        }

        if ($encoding !== 'json' || !is_string($raw)) {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    private static function encode(mixed $value, string $encoding): mixed
    {
        return $encoding === 'json' ? wp_json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $value;
    }
}
