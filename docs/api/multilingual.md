# Multilingual

What Føhn asks a multilingual plugin, whichever plugin it is. One adapter for each plugin implements it: Polylang and WPML. The page cache, the settings pages, the search and the place locator use it, so they work with each plugin that has an adapter.

Languages are named by their code, as the plugin knows them (`en`, `fr`).

## Signature

```php
<?php

namespace Studiometa\Foehn\Contracts;

use WP_Post;
use WP_Term;

interface Multilingual
{
    public function defaultLanguage(): string;
    public function currentLanguage(): string;
    public function adminLanguage(): ?string;

    /** @return array<string, string> */
    public function languages(): array;

    public function isTranslatedPostType(string $postType): bool;
    public function isTranslatedTaxonomy(string $taxonomy): bool;
    public function language(WP_Post|WP_Term $object): ?string;

    /** @return array<string, int> */
    public function translations(WP_Post|WP_Term $object): array;

    /** @return array<string, int> */
    public function allTranslations(WP_Post|WP_Term $object): array;

    public function url(string $language): string;
    public function queryLanguage(?string $language): string;

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function inLanguage(string $language, callable $callback): mixed;

    /** @return list<array{code: string, name: string, url: string, current: bool, translated: bool}> */
    public function switcher(): array;
}
```

## Methods

| Method                   | Returns                                                                                                                                                                                                 |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `defaultLanguage()`      | The code of the default language                                                                                                                                                                        |
| `currentLanguage()`      | The language of the current front-end request, or the default language when the plugin has not found it yet                                                                                             |
| `adminLanguage()`        | The language selected in the admin bar, or `null` when "all languages" is selected                                                                                                                      |
| `languages()`            | Every language, in the order of the plugin, as code => name                                                                                                                                             |
| `isTranslatedPostType()` | Whether the posts of the post type have a language. The posts of a post type that is not translated show in every language                                                                              |
| `isTranslatedTaxonomy()` | Whether the terms of the taxonomy have a language                                                                                                                                                       |
| `language()`             | The language of a post or a term, whatever its status, or `null`                                                                                                                                        |
| `translations()`         | The published translations of a post or a term, the object itself included, as code => id                                                                                                               |
| `allTranslations()`      | The translations of a post or a term, the object itself included, as code => id, whatever their status                                                                                                  |
| `url()`                  | The URL of the home page of a language                                                                                                                                                                  |
| `queryLanguage()`        | The value of the `lang` argument of a query (`WP_Query`, `get_posts()`, `get_terms()`) for a language, or for every language with `null`: `''` for Polylang, `all` for WPML                             |
| `inLanguage()`           | The value of a callback run in a language, as in a request for that language. WPML gives the post of the current language for the id of a translation, so read the URL of a translation in its language |
| `switcher()`             | The language switcher of the current request: one item for each language. See [Language switcher](/guide/multilingual#language-switcher)                                                                |

## Write

`Studiometa\Foehn\Contracts\MultilingualWriter` is a separate contract, implemented by the Polylang adapter only:

```php
interface MultilingualWriter
{
    public function setLanguage(WP_Post|WP_Term $object, string $code): void;

    /**
     * @param array<string, int> $codeToId
     * @param 'post'|'term' $type
     */
    public function linkTranslations(array $codeToId, string $type): void;

    public function copyPost(WP_Post $from, WP_Post $to, string $code): void;
}
```

`Studiometa\Foehn\multilingualWriter()` gives it when Polylang is active, else `null`. See [Write the language and the translations](/guide/multilingual#write-the-language-and-the-translations).

## Get the adapter

`Studiometa\Foehn\multilingual()` gives the adapter of the active plugin, or `null` on a site with one language:

```php
use function Studiometa\Foehn\multilingual;

$language = multilingual()?->currentLanguage();
```

`Studiometa\Foehn\languages()` gives `switcher()`, or an empty list. See [Helpers](./helpers#multilingual).

## Related

- [Guide: Multilingual](/guide/multilingual)
- [Helpers](./helpers)
