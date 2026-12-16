<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Contracts;

use WP_Post;
use WP_Term;

/**
 * What Føhn asks a multilingual plugin, whichever plugin it is.
 *
 * Languages are named by their code, as the plugin knows them (`en`, `fr`). One
 * adapter for each plugin implements it: Polylang and WPML. Føhn turns the
 * adapter on when its plugin is active, and {@see \Studiometa\Foehn\multilingual()}
 * gives it, or null on a site with one language.
 */
interface Multilingual
{
    /**
     * The code of the default language.
     */
    public function defaultLanguage(): string;

    /**
     * The code of the language of the current request on the front end, or the default
     * language when the plugin has not found it yet.
     */
    public function currentLanguage(): string;

    /**
     * The code of the language selected in the admin bar, or null when "all languages"
     * is selected.
     */
    public function adminLanguage(): ?string;

    /**
     * Every language of the site, in the order of the plugin, as code => name.
     *
     * @return array<string, string>
     */
    public function languages(): array;

    /**
     * Whether the posts of a post type have a language and translations. The posts of
     * a post type that is not translated have no language, and show in every language.
     */
    public function isTranslatedPostType(string $postType): bool;

    /**
     * Whether the terms of a taxonomy have a language and translations. The terms of a
     * taxonomy that is not translated have no language, and show in every language.
     */
    public function isTranslatedTaxonomy(string $taxonomy): bool;

    /**
     * The code of the language of a post or a term, whatever its status, or null when
     * it has none.
     */
    public function language(WP_Post|WP_Term $object): ?string;

    /**
     * The published translations of a post or a term, the object itself included, as
     * code => id.
     *
     * @return array<string, int>
     */
    public function translations(WP_Post|WP_Term $object): array;

    /**
     * The translations of a post or a term, the object itself included, as code => id,
     * whatever their status: drafts, pending and private posts too. A tool that reads
     * or writes content, such as a machine translation, needs them. A visitor needs
     * {@see self::translations()}.
     *
     * @return array<string, int>
     */
    public function allTranslations(WP_Post|WP_Term $object): array;

    /**
     * The URL of the home page of a language.
     */
    public function url(string $language): string;

    /**
     * The value of the `lang` argument of a query (`WP_Query`, `get_posts()`,
     * `get_terms()`) that reads the posts or the terms of a language, or of every
     * language with null.
     *
     * The plugins read the same argument, but not the same value for every language:
     * an empty string for Polylang, `all` for WPML.
     */
    public function queryLanguage(?string $language): string;

    /**
     * Run a callback in a language, as a request in that language would: the plugin
     * reads the posts and gives the URLs of that language. The language of the request
     * comes back after the callback.
     *
     * WPML gives the post of the current language for the id of its translation
     * (`get_permalink()` of a French post gives the English URL in an English request),
     * so the URL of a translation is read in its language.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function inLanguage(string $language, callable $callback): mixed;

    /**
     * The language switcher of the current request on the front end: one item for each
     * language, in the order of the plugin.
     *
     * The `url` of a language is the same page in that language: the translation of a
     * post or a term, the archive, the search or the front page of that language. When
     * the page has no translation in it, `translated` is false and `url` is the home
     * page of the language.
     *
     * @return list<array{code: string, name: string, url: string, current: bool, translated: bool}>
     */
    public function switcher(): array;
}
