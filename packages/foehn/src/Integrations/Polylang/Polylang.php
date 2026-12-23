<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Integrations\Polylang;

use Studiometa\Foehn\Contracts\Multilingual;
use Studiometa\Foehn\Contracts\MultilingualWriter;
use WP_Post;
use WP_Term;

/**
 * The {@see Multilingual} and {@see MultilingualWriter} contracts, answered by Polylang
 * through its `pll_*` functions.
 *
 * Polylang is a plugin of the site, never a dependency of the framework. Free Polylang
 * is enough: Føhn calls only the functions of its public API.
 *
 * @see https://polylang.pro/doc/function-reference/
 */
final readonly class Polylang implements Multilingual, MultilingualWriter
{
    /**
     * Whether Polylang is loaded and has at least one language.
     *
     * Without a language, Polylang does not filter anything, and the site has one
     * language as far as Føhn is concerned.
     */
    public static function isActive(): bool
    {
        return function_exists('pll_languages_list') && pll_languages_list() !== [];
    }

    /**
     * The copies of a rewrite rule under the prefix of each language.
     *
     * Polylang adds its language prefix to the rules of WordPress, not to a rule that a
     * project adds: `/en/webhook/` would be a 404. This applies when the language is a
     * directory of the URL. The default language has no copy when its prefix is hidden.
     *
     * @return list<array{regex: string, query: string}>
     */
    public static function localizedRewriteRules(string $regex, string $query): array
    {
        /** @var object{options?: \ArrayAccess<string, mixed>|array<string, mixed>}|null $polylang */
        $polylang = function_exists('PLL') ? PLL() : null;
        $options = $polylang->options ?? null;

        // 1 is the "directory name" setting.
        if ($options === null || (int) ($options['force_lang'] ?? 0) !== 1 || !str_contains($query, '?')) {
            return [];
        }

        $hidden = $options['hide_default'] ?? false ? (string) pll_default_language() : '';
        $base = $options['rewrite'] ?? true ? '' : 'language/';
        $rules = [];

        foreach (pll_languages_list(['fields' => 'slug']) as $code) {
            if ($code === $hidden) {
                continue;
            }

            $rules[] = [
                'regex' => '^' . $base . $code . '/' . ltrim($regex, '^'),
                'query' => preg_replace('/\?/', '?lang=' . $code . '&', $query, 1) ?? $query,
            ];
        }

        return $rules;
    }

    public function defaultLanguage(): string
    {
        $language = pll_default_language();

        return is_string($language) ? $language : '';
    }

    public function currentLanguage(): string
    {
        $language = pll_current_language();

        return is_string($language) && $language !== '' ? $language : $this->defaultLanguage();
    }

    /**
     * In the admin, Polylang sets its current language to the language of the admin bar
     * filter, and to none when "all languages" is selected.
     */
    public function adminLanguage(): ?string
    {
        $language = pll_current_language();

        return is_string($language) && $language !== '' ? $language : null;
    }

    public function languages(): array
    {
        $codes = pll_languages_list(['fields' => 'slug']);
        $names = pll_languages_list(['fields' => 'name']);

        return array_combine($codes, count($names) === count($codes) ? $names : $codes);
    }

    public function isTranslatedPostType(string $postType): bool
    {
        return pll_is_translated_post_type($postType);
    }

    public function isTranslatedTaxonomy(string $taxonomy): bool
    {
        return pll_is_translated_taxonomy($taxonomy);
    }

    public function language(WP_Post|WP_Term $object): ?string
    {
        $language = $object instanceof WP_Term
            ? pll_get_term_language($object->term_id)
            : pll_get_post_language($object->ID);

        return is_string($language) && $language !== '' ? $language : null;
    }

    public function translations(WP_Post|WP_Term $object): array
    {
        $translations = $this->allTranslations($object);

        if ($object instanceof WP_Term) {
            return $translations;
        }

        // Polylang keeps the link to a draft too, but a visitor cannot open it.
        return array_filter($translations, static fn(int $id): bool => get_post_status($id) === 'publish');
    }

    public function allTranslations(WP_Post|WP_Term $object): array
    {
        return array_map(
            intval(...),
            $object instanceof WP_Term
                ? pll_get_term_translations($object->term_id)
                : pll_get_post_translations($object->ID),
        );
    }

    public function setLanguage(WP_Post|WP_Term $object, string $code): void
    {
        if ($object instanceof WP_Term) {
            pll_set_term_language($object->term_id, $code);

            return;
        }

        pll_set_post_language($object->ID, $code);
    }

    public function linkTranslations(array $codeToId, string $type): void
    {
        if ($type === 'term') {
            pll_save_term_translations($codeToId);

            return;
        }

        pll_save_post_translations($codeToId);
    }

    public function copyPost(WP_Post $from, WP_Post $to, string $code): void
    {
        /** @var object{sync?: object{taxonomies: object, post_metas: object}, options?: \ArrayAccess<string, mixed>|array<string, mixed>}|null $polylang */
        $polylang = function_exists('PLL') ? PLL() : null;
        $sync = $polylang->sync ?? null;

        // Polylang loads its synchronization only when it has languages. It copies the terms and the post format,
        // then the page template, the featured image and the meta, as when a person adds a translation.
        if (!is_object($sync)) {
            return;
        }

        // @mago-expect analysis:ambiguous-object-method-access
        $sync->taxonomies->copy($from->ID, $to->ID, $code);
        // @mago-expect analysis:ambiguous-object-method-access
        $sync->post_metas->copy($from->ID, $to->ID, $code);
        // Polylang leaves out the taxonomies that are not translated: without this, the translation has none.
        $this->copyMissingTerms($from, $to, $code);

        $options = $polylang->options['sync'] ?? [];

        // The date is copied only when the synchronization of the date is on.
        if (is_array($options) && in_array('post_date', $options, true)) {
            // @mago-expect analysis:possibly-invalid-argument
            wp_update_post([
                'ID' => $to->ID,
                'post_date' => $from->post_date,
                'post_date_gmt' => $from->post_date_gmt,
                'edit_date' => true,
            ]);
        }
    }

    public function copyMissingTerms(WP_Post $from, WP_Post $to, string $code): bool
    {
        $assigned = false;

        foreach (get_post_taxonomies($from->ID) as $taxonomy) {
            // The taxonomies of Polylang hold the language and the translations of a post.
            if (in_array($taxonomy, ['language', 'post_translations'], true)) {
                continue;
            }

            $translated = pll_is_translated_taxonomy($taxonomy);

            $has = wp_get_object_terms($to->ID, $taxonomy, ['fields' => 'ids']);

            if (!is_array($has) || $has !== []) {
                continue;
            }

            $ids = [];

            $terms = get_the_terms($from->ID, $taxonomy);

            foreach (is_array($terms) ? $terms : [] as $term) {
                // A taxonomy that is not translated has the same terms in each language.
                $translation = $translated ? pll_get_term($term->term_id, $code) : $term->term_id;

                if (is_int($translation) && $translation > 0) {
                    $ids[] = $translation;
                }
            }

            if ($ids === []) {
                continue;
            }

            wp_set_object_terms($to->ID, $ids, $taxonomy);
            $assigned = true;
        }

        return $assigned;
    }

    public function insertTerm(string $name, string $taxonomy, string $code, array $args = []): int|\WP_Error
    {
        $term = pll_insert_term($name, $taxonomy, $code, $args);

        return is_array($term) ? (int) $term['term_id'] : $term;
    }

    public function copyTerm(WP_Term $from, WP_Term $to, string $code): void
    {
        /** @var object{sync?: object{term_metas: object}}|null $polylang */
        $polylang = function_exists('PLL') ? PLL() : null;
        $sync = $polylang->sync ?? null;

        // Polylang copies the term meta that its filter `pll_copy_term_metas` lists. It does it itself in Polylang Pro
        // only, so Føhn asks the same object.
        if (!is_object($sync)) {
            return;
        }

        // @mago-expect analysis:ambiguous-object-method-access
        $sync->term_metas->copy($from->term_id, $to->term_id, $code);
    }

    public function menu(string $location, string $code): int
    {
        return new Menus($this->defaultLanguage())->menu($location, $code);
    }

    public function setMenu(string $location, string $code, int $menuId): bool
    {
        return new Menus($this->defaultLanguage())->setMenu($location, $code, $menuId);
    }

    public function urlIn(string $url, string $code): string
    {
        return new Menus($this->defaultLanguage())->urlIn($url, $code);
    }

    public function url(string $language): string
    {
        return pll_home_url($language);
    }

    /**
     * Polylang reads every language when `lang` is empty.
     */
    public function queryLanguage(?string $language): string
    {
        return $language ?? '';
    }

    /**
     * Polylang gives each post and each term the URL of its own language, whatever the
     * current language: the callback runs as it is.
     */
    public function inLanguage(string $language, callable $callback): mixed
    {
        return $callback();
    }

    /**
     * The raw elements of the Polylang switcher. Polylang finds the same page in each
     * language: a post, a page, a term, a post type archive, a date archive, the search,
     * the front page and the posts page. `hide_if_empty` is off, so a language without
     * posts is in the list too. A language without a translation has
     * `no_translation` and the URL of its home page.
     */
    public function switcher(): array
    {
        $elements = pll_the_languages(['raw' => true, 'hide_if_empty' => false]);

        if (!is_array($elements)) {
            return [];
        }

        $items = [];

        foreach ($elements as $element) {
            $items[] = [
                'code' => $element['slug'],
                'name' => $element['name'],
                'url' => $element['url'],
                'current' => $element['current_lang'],
                'translated' => !$element['no_translation'],
            ];
        }

        return $items;
    }
}
