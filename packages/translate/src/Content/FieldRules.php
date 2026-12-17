<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use Studiometa\Foehn\Translate\Wpml\DeclaredFields;
use Studiometa\Foehn\Translations\TranslationMode;
use WP_Post;
use WP_Term;

/**
 * The meta keys of an object that Føhn translates, from the three places that can say it: Polylang (the
 * hand-written `wpml-config.xml`), the declared post meta and the ACF fields. A declaration wins over Polylang, which is
 * the fallback.
 *
 * @see PostFields
 */
final readonly class FieldRules
{
    /**
     * @param 'post'|'term' $type The kind of object whose meta is translated.
     */
    public function __construct(
        private AcfFields $acf,
        private ?DeclaredFields $declared,
        private string $type,
    ) {}

    /**
     * The keys to translate, with the paths of their texts (true is all of them) and their encoding.
     *
     * @return array<string, array{paths: true|array<array-key, mixed>, encoding: string, once: bool}>
     */
    public function all(WP_Post|WP_Term $object): array
    {
        $keys = apply_filters("pll_{$this->type}_metas_to_export", []);
        $encodings = apply_filters("pll_{$this->type}_meta_encodings", []);
        $encodings = is_array($encodings) ? $encodings : [];
        $rules = [];

        foreach (is_array($keys) ? $keys : [] as $key => $paths) {
            $rules[(string) $key] = [
                'paths' => is_array($paths) ? $paths : true,
                'encoding' => (string) ($encodings[$key] ?? ''),
                'once' => false,
            ];
        }

        $subtype = $object instanceof WP_Post ? $object->post_type : $object->taxonomy;

        foreach ($this->declared?->meta($this->type, $subtype) ?? [] as $key => $declaration) {
            $mode = $declaration->mode;

            if ($mode === null || !$mode->translatesText()) {
                unset($rules[$key]);

                continue;
            }

            $rules[$key] = [
                'paths' =>
                    $rules[$key]['paths']
                        ?? ($declaration->texts === [] ? true : array_fill_keys($declaration->texts, true)),
                'encoding' => $rules[$key]['encoding'] ?? '',
                'once' => $mode === TranslationMode::TranslateOnce,
            ];
        }

        foreach ($object instanceof WP_Post ? $this->acf->modes($object) : [] as $field) {
            if ($field->container) {
                continue;
            }

            if (!$field->mode->translatesText()) {
                unset($rules[$field->key]);

                continue;
            }

            $rules[$field->key] = [
                'paths' => $rules[$field->key]['paths'] ?? $field->paths,
                'encoding' => $rules[$field->key]['encoding'] ?? '',
                'once' => $field->mode === TranslationMode::TranslateOnce,
            ];
        }

        return $rules;
    }
}
