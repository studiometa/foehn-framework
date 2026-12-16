<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Integrations\Wpml;

use Studiometa\Foehn\Contracts\Multilingual;
use WP_Post;
use WP_Term;

/**
 * The {@see Multilingual} contract, answered by WPML through the filters of its
 * public API (`wpml_active_languages`, `wpml_object_id`, `wpml_permalink`…).
 *
 * WPML is a plugin of the site, never a dependency of the framework. Føhn calls only
 * its hooks, not its classes, so the adapter works with the versions of WPML that have
 * these hooks (WPML 3.2 and later).
 *
 * @see https://wpml.org/documentation/support/wpml-coding-api/wpml-hooks-reference/
 */
final readonly class Wpml implements Multilingual
{
    /**
     * The code that WPML gives as its current language when "all languages" is
     * selected in the admin bar, and that a query takes to read every language.
     */
    private const string ALL = 'all';

    /**
     * Whether WPML is loaded and has a default language.
     *
     * WPML adds its API filters when it loads. Before the first step of its setup
     * wizard, it has no default language and no active language, and the site has one
     * language as far as Føhn is concerned. The default language is read, not the
     * active languages: `multilingual()` asks on each call, and `wpml_active_languages`
     * also builds the switcher URLs of the current page.
     */
    public static function isActive(): bool
    {
        if (has_filter('wpml_active_languages') === false) {
            return false;
        }

        $language = apply_filters('wpml_default_language', null);

        return is_string($language) && $language !== '';
    }

    public function defaultLanguage(): string
    {
        $language = apply_filters('wpml_default_language', null);

        return is_string($language) ? $language : '';
    }

    public function currentLanguage(): string
    {
        return $this->adminLanguage() ?? $this->defaultLanguage();
    }

    /**
     * In the admin, the current language of WPML is the language of the admin bar
     * filter, and `all` when "all languages" is selected.
     */
    public function adminLanguage(): ?string
    {
        $language = apply_filters('wpml_current_language', null);

        return is_string($language) && $language !== '' && $language !== self::ALL ? $language : null;
    }

    /**
     * The active languages in the order of the WPML settings, with their native names,
     * as Polylang names them.
     */
    public function languages(): array
    {
        $languages = [];

        foreach (self::activeLanguages() as $code => $language) {
            $languages[$code] = self::name($code, $language);
        }

        return $languages;
    }

    public function isTranslatedPostType(string $postType): bool
    {
        return self::flag(apply_filters('wpml_is_translated_post_type', false, $postType));
    }

    public function isTranslatedTaxonomy(string $taxonomy): bool
    {
        return self::flag(apply_filters('wpml_is_translated_taxonomy', false, $taxonomy));
    }

    /**
     * WPML names a term by its `term_taxonomy_id` in `wpml_element_language_code`, and
     * a post by its id. An object of a type that WPML does not translate has no
     * language, as with Polylang.
     */
    public function language(WP_Post|WP_Term $object): ?string
    {
        if (!$this->isTranslated($object)) {
            return null;
        }

        $language = apply_filters(
            'wpml_element_language_code',
            null,
            $object instanceof WP_Term
                ? ['element_id' => $object->term_taxonomy_id, 'element_type' => $object->taxonomy]
                : ['element_id' => $object->ID, 'element_type' => $object->post_type],
        );

        return is_string($language) && $language !== '' ? $language : null;
    }

    /**
     * WPML keeps the link to a draft too, but a visitor cannot open it.
     */
    public function translations(WP_Post|WP_Term $object): array
    {
        if ($object instanceof WP_Term) {
            return $this->allTranslations($object);
        }

        return array_filter(
            $this->allTranslations($object),
            static fn(int $id): bool => get_post_status($id) === 'publish',
        );
    }

    /**
     * The translation of the object in each active language, from `wpml_object_id`,
     * which gives null in a language without a translation.
     */
    public function allTranslations(WP_Post|WP_Term $object): array
    {
        if ($this->language($object) === null) {
            return [];
        }

        [$id, $type] = $object instanceof WP_Term
            ? [$object->term_id, $object->taxonomy]
            : [$object->ID, $object->post_type];
        $translations = [];

        foreach (array_keys(self::activeLanguages()) as $language) {
            $translation = apply_filters('wpml_object_id', $id, $type, false, $language);

            if (!is_numeric($translation) || (int) $translation <= 0) {
                continue;
            }

            $translations[$language] = (int) $translation;
        }

        return $translations;
    }

    /**
     * The `home` option, converted to the language by `wpml_permalink`: the folder, the
     * domain or the `?lang=` argument of the language, as the WPML settings say.
     * `home_url()` is not the start: WPML already adds the current language to it.
     */
    public function url(string $language): string
    {
        $home = trailingslashit((string) get_option('home'));
        $url = apply_filters('wpml_permalink', $home, $language);

        return is_string($url) && $url !== '' ? $url : $home;
    }

    /**
     * WPML reads every language when `lang` is `all`.
     */
    public function queryLanguage(?string $language): string
    {
        return $language ?? self::ALL;
    }

    /**
     * `wpml_switch_language` with a code opens the language, and with null gives back
     * the language that was current before. With "Adjust IDs" on, the WPML default,
     * WPML gives the translation in the current language for an id: the French post
     * for the id of the English post in a French request.
     */
    public function inLanguage(string $language, callable $callback): mixed
    {
        do_action('wpml_switch_language', $language);

        try {
            return $callback();
        } finally {
            do_action('wpml_switch_language', null);
        }
    }

    /**
     * The language switcher of WPML (`wpml_active_languages`). WPML finds the same page
     * in each language. `skip_missing` is off, so a language without a translation is
     * in the list too, with `missing` and the URL of its home page.
     */
    public function switcher(): array
    {
        $current = apply_filters('wpml_current_language', null);
        $items = [];

        foreach (self::activeLanguages() as $code => $language) {
            $url = $language['url'] ?? null;

            $items[] = [
                'code' => $code,
                'name' => self::name($code, $language),
                'url' => is_string($url) && $url !== '' ? $url : $this->url($code),
                'current' => $code === $current || self::flag($language['active'] ?? null),
                'translated' => !self::flag($language['missing'] ?? null),
            ];
        }

        return $items;
    }

    private function isTranslated(WP_Post|WP_Term $object): bool
    {
        return $object instanceof WP_Term
            ? $this->isTranslatedTaxonomy($object->taxonomy)
            : $this->isTranslatedPostType($object->post_type);
    }

    /**
     * The active languages of WPML, as code => the array WPML gives for each.
     *
     * @return array<string, array<array-key, mixed>>
     */
    private static function activeLanguages(): array
    {
        $languages = apply_filters('wpml_active_languages', null, ['skip_missing' => 0]);

        if (!is_array($languages)) {
            return [];
        }

        $active = [];

        foreach ($languages as $key => $language) {
            if (!is_array($language)) {
                continue;
            }

            $code = $language['code'] ?? $language['language_code'] ?? $key;

            if (is_string($code) && $code !== '') {
                $active[$code] = $language;
            }
        }

        return $active;
    }

    /**
     * A flag as WPML gives it: a boolean, or `1` and `0` as an integer or a string.
     */
    private static function flag(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1';
    }

    /**
     * The native name of a language, as WPML gives it, or its code.
     *
     * @param array<array-key, mixed> $language
     */
    private static function name(string $code, array $language): string
    {
        foreach (['native_name', 'translated_name', 'display_name'] as $key) {
            $name = $language[$key] ?? null;

            if (is_string($name) && $name !== '') {
                return $name;
            }
        }

        return $code;
    }
}
