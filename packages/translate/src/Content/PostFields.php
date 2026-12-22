<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use Studiometa\Foehn\Translate\Format;
use WP_Post;
use WP_Term;

/**
 * The meta of a post that Føhn translates, and the meta that it copies.
 *
 * The keys to translate come from Polylang, which reads them in `wpml-config.xml` (`action="translate"`):
 * the `pll_post_metas_to_export` filter gives the keys and the sub keys of `<custom-fields-texts>`, and the
 * `pll_post_meta_encodings` filter gives the encoding of a key. The ACF fields with the WPML preference
 * "translate" are added ({@see AcfFields}).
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
    ) {}

    /**
     * The keys to translate, with the paths of their texts (true is all of them) and their encoding.
     *
     * @return array<string, array{paths: true|array<array-key, mixed>, encoding: string}>
     */
    public function rules(WP_Post|WP_Term $object): array
    {
        $keys = apply_filters("pll_{$this->type}_metas_to_export", []);
        $encodings = apply_filters("pll_{$this->type}_meta_encodings", []);
        $encodings = is_array($encodings) ? $encodings : [];
        $rules = [];

        foreach (is_array($keys) ? $keys : [] as $key => $paths) {
            $rules[(string) $key] = [
                'paths' => is_array($paths) ? $paths : true,
                'encoding' => (string) ($encodings[$key] ?? ''),
            ];
        }

        foreach ($object instanceof WP_Post ? $this->acf->keys($object) : [] as $key) {
            $rules[$key] ??= ['paths' => true, 'encoding' => ''];
        }

        return $rules;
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
    public function translate(WP_Post|WP_Term $source, SegmentTranslator $segments): array
    {
        $id = $source instanceof WP_Term ? $source->term_id : $source->ID;

        /** @var array<string, array{mixed, true|array<array-key, mixed>, string}> $fields */
        $fields = [];

        foreach ($this->rules($source) as $key => $rule) {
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
     * Copy the ACF references (`_<key>`) of the meta that a translation has, so that ACF reads them as fields.
     * Polylang does not copy a meta whose key starts with an underscore.
     *
     * An ACF field to translate is not in the meta that Polylang copies. When the engine did not change it (its
     * value is empty or the same in the two languages), the value of the source is copied here.
     *
     * @param positive-int $to
     * @param list<string> $translated The keys that were translated.
     */
    public function copyReferences(WP_Post $source, int $to, string $code, array $translated): void
    {
        $copied = CopiedMeta::keys($source->ID, $to, $code);

        $acf = $this->acf->keys($source);

        foreach (array_diff($acf, $translated) as $key) {
            $value = get_post_meta($source->ID, $key, true);

            if ($value === '' || $value === [] || $value === null) {
                delete_post_meta($to, $key);

                continue;
            }

            update_post_meta($to, $key, wp_slash($value));
        }

        // A field to translate that the engine did not change (or that is empty): Polylang does not copy it, so the
        // value of the source is copied here, and an old value is deleted when the source is empty.
        foreach (array_diff(array_keys($this->rules($source)), $acf, $translated) as $key) {
            $value = get_post_meta($source->ID, (string) $key, true);

            if ($value === '' || $value === [] || $value === null) {
                delete_post_meta($to, (string) $key);

                continue;
            }

            update_post_meta($to, (string) $key, wp_slash($value));
        }

        foreach (array_unique([...$translated, ...$acf, ...$copied]) as $name) {
            $key = (string) $name;
            $reference = get_post_meta($source->ID, '_' . $key, true);

            if (is_string($reference) && str_starts_with($reference, 'field_')) {
                update_post_meta($to, '_' . $key, $reference);
            }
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
