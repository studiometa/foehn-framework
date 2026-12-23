# Multilingual

Føhn works with two multilingual plugins: [Polylang](https://wordpress.org/plugins/polylang/) and [WPML](https://wpml.org/). It requires neither. When a site activates one of them, Føhn turns on the adapter of this plugin, and the features on this page work the same way with both. A project can change the plugin and keep its templates and its code.

| Plugin   | Føhn turns on the adapter when                                              | What the adapter calls                                            |
| -------- | --------------------------------------------------------------------------- | ----------------------------------------------------------------- |
| Polylang | Polylang is active and has at least one language.                           | The `pll_*` functions of its public API. Free Polylang is enough. |
| WPML     | WPML is active (`sitepress-multilingual-cms`) and its setup wizard is done. | The filters and actions of its public API (the `wpml_*` hooks).   |

A site does not run both plugins. When both are active, Føhn uses Polylang.

## The `Multilingual` contract

The rest of Føhn does not call the plugin. It asks the `Studiometa\Foehn\Contracts\Multilingual` contract, which one adapter for each plugin implements: `Studiometa\Foehn\Integrations\Polylang\Polylang` and `Studiometa\Foehn\Integrations\Wpml\Wpml`. `Studiometa\Foehn\multilingual()` gives the adapter of the site, or `null` on a site with one language:

```php
use function Studiometa\Foehn\multilingual;

$multilingual = multilingual();

$multilingual?->defaultLanguage();          // 'en'
$multilingual?->currentLanguage();          // 'fr', the language of the request
$multilingual?->adminLanguage();            // 'fr', or null for "all languages" in the admin bar
$multilingual?->languages();                // ['en' => 'English', 'fr' => 'Français']
$multilingual?->isTranslatedPostType('post'); // true when the posts of the type have a language
$multilingual?->isTranslatedTaxonomy('category'); // true when the terms of the taxonomy have a language
$multilingual?->language($post);            // 'fr', whatever the status of the post
$multilingual?->translations($post);        // ['en' => 12, 'fr' => 13], published only
$multilingual?->allTranslations($post);     // ['en' => 12, 'fr' => 13, 'de' => 14], whatever the status
$multilingual?->url('fr');                  // the French home page
$multilingual?->queryLanguage(null);        // '' (Polylang) or 'all' (WPML): the `lang` query argument for every language
$multilingual?->inLanguage('fr', fn () => get_permalink($id)); // a callback run in a language
$multilingual?->switcher();                 // the language switcher of the current request
```

| Method                   | Returns                                                                                                                 |
| ------------------------ | ----------------------------------------------------------------------------------------------------------------------- |
| `defaultLanguage()`      | The code of the default language.                                                                                       |
| `currentLanguage()`      | The code of the language of the request. The default language before the plugin has found it.                           |
| `adminLanguage()`        | The code of the language selected in the admin bar, or `null` when "all languages" is selected.                         |
| `languages()`            | Every language, as code => name.                                                                                        |
| `isTranslatedPostType()` | Whether the posts of a post type have a language. The posts of a type that is not translated show in every language.    |
| `isTranslatedTaxonomy()` | Whether the terms of a taxonomy have a language. The terms of a taxonomy that is not translated show in every language. |
| `language()`             | The code of the language of a `WP_Post` or a `WP_Term`, whatever its status, or `null` when it has none.                |
| `translations()`         | The translations of a `WP_Post` or a `WP_Term`, the object included, as code => id. Posts: published only.              |
| `allTranslations()`      | The translations of a `WP_Post` or a `WP_Term`, the object included, as code => id, whatever their status.              |
| `url()`                  | The URL of the home page of a language.                                                                                 |
| `queryLanguage()`        | The value of the `lang` argument of a query for a language, or for every language with `null`.                          |
| `inLanguage()`           | The value of a callback run in a language, as in a request for that language.                                           |
| `switcher()`             | The language switcher of the current request. See [Language switcher](#language-switcher).                              |

### Write the language and the translations

`Studiometa\Foehn\Contracts\MultilingualWriter` writes what `Multilingual` reads. It is a separate contract, so the WPML adapter, which does not write, keeps answering the reads. Only the Polylang adapter implements it. `Studiometa\Foehn\multilingualWriter()` gives it when Polylang is active, and `null` with WPML or on a site with one language:

```php
use function Studiometa\Foehn\multilingualWriter;

$writer = multilingualWriter();

$writer?->setLanguage($post, 'fr');                          // a WP_Post or a WP_Term
$writer?->linkTranslations(['en' => 12, 'fr' => 13], 'post'); // or 'term'
$writer?->copyPost($source, $translation, 'fr');
```

| Method               | What it does                                                                                                                                                     |
| -------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `setLanguage()`      | Gives a post or a term a language, by its code (`pll_set_post_language()`, `pll_set_term_language()`).                                                           |
| `linkTranslations()` | Links posts or terms as translations of one another, from code => id. Give every translation of the group: Polylang replaces the group of each id with this one. |
| `copyPost()`         | Copies to a translation what Polylang copies when a person adds it with the "+" of the language box: the terms that have a translation, the post format, the featured image, the page template, the date (when Polylang synchronizes it) and the meta that Polylang copies. Call it after `setLanguage()` and `linkTranslations()`. |

## What Føhn does automatically

| Feature         | Effect with Polylang or WPML                                                            | Details                                             |
| --------------- | --------------------------------------------------------------------------------------- | --------------------------------------------------- |
| Twig            | `languages()` gives the language switcher of the current page.                          | [Language switcher](#language-switcher)             |
| Page cache      | A saved post also purges its translations and the home page of each of their languages. | [Page cache](#page-cache)                           |
| Settings pages  | A setting declared `translatable` stores one value for each language.                   | [Translatable settings](#translatable-settings)     |
| Database export | Polylang: nothing to do. WPML: a built-in preset keeps its tables.                      | [Database export](#database-export)                 |
| Images          | `/_image/` URLs have no language prefix, on the host of the page.                       | [Images and other routes](#images-and-other-routes) |
| Browser errors  | The collector accepts the reports of the host of each language.                         | [Images and other routes](#images-and-other-routes) |
| Places, search  | Each language has its own places and its own search index.                              | [Places and search](#places-and-search)             |

## Language switcher

`languages()` gives one item for each language, in the order of the plugin. It exists in Twig and in PHP (`Studiometa\Foehn\languages()`). The theme writes its own markup. This switcher shows the current language and the languages that translate the page, and no switcher when only the current language is left:

```twig
{% set items = languages()|filter(item => item.current or item.translated) %}
{% if items|length > 1 %}
    <ul>
        {% for item in items %}
            <li>
                <a href="{{ item.url }}" hreflang="{{ item.code }}" lang="{{ item.code }}"{% if item.current %} aria-current="true"{% endif %}>
                    {{ item.name }}
                </a>
            </li>
        {% endfor %}
    </ul>
{% endif %}
```

| Key          | Value                                                            |
| ------------ | ---------------------------------------------------------------- |
| `code`       | The language code, such as `fr`.                                 |
| `name`       | The language name, such as `Français`.                           |
| `url`        | The same page in the language, or the home page of the language. |
| `current`    | Whether it is the language of the request.                       |
| `translated` | Whether the current page has a translation in the language.      |

The items come from the switcher of the plugin: `pll_the_languages()` with `raw` for Polylang, the `wpml_active_languages` filter for WPML. The name is the name of the language in this language (`Français`). The plugin finds the same page in each language. With Polylang:

| Page                           | The URL in another language                                                        |
| ------------------------------ | ---------------------------------------------------------------------------------- |
| A post or a page               | Its published translation.                                                         |
| A category, a tag, a term      | Its translation, when the translated term has posts.                               |
| A post type archive            | The archive in the language, when the post type is translated and has posts in it. |
| A date or author archive       | The same archive in the language, when it has posts in it.                         |
| The search                     | The same search in the language.                                                   |
| The front page, the posts page | The front page or the posts page of the language.                                  |

WPML finds the translation of a post, a page and a term, and the same archive in each language. When the plugin finds no page, `translated` is false and `url` is the home page of the language. A language without posts is in the list too. The plugin finds the same page only in a front-end request. The list is empty on a site with one language.

Føhn does not print `hreflang` links in the `<head>`: Polylang and WPML print them.

## Page cache

The language switcher of a translation links to the post, so a saved post also purges:

- the page of each published translation;
- the home page of the language of each translation;
- the home page of the language of the post, also when the post is unpublished.

WPML gives the post of the current language for the id of a translation (the "Adjust IDs for multilingual functionality" setting, on by default). So the purge reads the URL of each translation in its own language, with `inLanguage()`.

The three URL modes of Polylang and WPML work with the [page cache](/guide/page-cache):

| URL mode                                  | What the project sets                                                                                             |
| ----------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| The language in a folder (`/fr/`)         | Nothing. Each language has its own paths.                                                                         |
| A subdomain or a domain for each language | `PageCacheConfig::$hosts`: the other hosts, such as `['fr.example.com']`. A request for another host is a bypass. |
| The `?lang=` query argument               | `cacheQueryArgs: ['lang' => ['en', 'fr']]`, so each language has its own file.                                    |

```php
return new PageCacheConfig(
    enabled: true,
    hosts: ['fr.example.com', 'de.example.com'],
);
```

The warm-up reads one sitemap: `warmSitemap`, or the sitemap of Rank Math, or the core sitemap (`/wp-sitemap.xml`), where Polylang lists the pages of every language. Make sure that it lists the pages of every language.

## Translatable settings

A [settings page](/guide/settings-pages) setting declared `translatable` stores one value for each language, as ACF and ACFML do for options pages. Other settings keep one value for all languages.

```php
public static function settings(): array
{
    return [
        'theme_tagline' => Setting::string(label: 'Tagline', translatable: true),
        'theme_phone' => Setting::string(label: 'Phone', control: 'tel'),
    ];
}
```

- **Storage.** `theme_tagline` holds the value of the default language, and `theme_tagline_fr` the French value.
- **Editing.** The settings page edits the language selected in the admin bar. With "all languages" selected, it edits the default language and shows a notice that asks to select a language.
- **Reading.** `Settings::get('theme_tagline')` reads the language of the request. An empty translation reads the value of the default language.

Only `Setting::string()` takes `translatable`, and not with `options`: a select always posts one of its options, so its translation could never read the default language. A Customizer section ignores it. Without a multilingual plugin, a translatable setting has one value, `theme_tagline`.

## Database export

Polylang keeps the languages and the links between translations in taxonomies (`language`, `term_language`, `post_translations`, `term_translations`) and its settings in the `polylang` option. [`wp foehn db:export`](/guide/database-export) keeps the core tables, so no rule is necessary.

WPML keeps them in its own `icl_*` tables. The built-in `WPML` preset of `db:export` keeps the tables that a copy of the site needs (the translations, the languages, the strings), and only the structure of the tables of the translation jobs. See [Database export](/guide/database-export).

## Images and other routes

Some routes have one place for the whole site, whatever the language:

- **Images.** A [`/_image/`](/guide/images) URL never has the language prefix: a French page links to `/_image/…`, not `/fr/_image/…`. The path comes from the `home` option, which neither plugin changes. The scheme and the host come from the home page of the current language, so with a domain or a subdomain for each language, a page links to the images of its own host. The rewrite rule answers on every host of the site.
- **Browser errors.** The [browser error collector](/guide/browser-errors) refuses a report whose `Origin` is not a host of the site. The hosts are the host of `home_url()` and the host of the home page of each language, so a site with one domain for each language works.

## Places and search

- **[Places](/guide/places).** The search of the place locator gives the published places of the current language only, also in the facet counts. The address search in the editor uses the content language, and on the site the language of the page.
- **[Search](/guide/search).** Each language has its own index, with the stemming of that language. A post goes into the index of its language. The search page and the suggestions read the index of the current language. A post of a post type that the plugin does not translate goes into the index of each language. The indexer reads the posts of every language with `queryLanguage(null)`: an empty `lang` for Polylang, `all` for WPML. WPML limits a query with an empty `lang` to the current language.

## WPML

The adapter uses only the public hooks of WPML. It works with WPML Multilingual CMS alone: String Translation and ACFML are not necessary for Føhn.

| Contract method   | WPML                                                                                                                    |
| ----------------- | ----------------------------------------------------------------------------------------------------------------------- |
| `languages()`     | The active languages of `wpml_active_languages`, in the order of the WPML settings, with their native names.            |
| `adminLanguage()` | `wpml_current_language`: the language of the admin bar, or `null` when "All languages" is selected (WPML gives `all`).  |
| `language()`      | `wpml_element_language_code`. `null` for a post type or a taxonomy that WPML does not translate.                        |
| `translations()`  | `wpml_object_id` in each active language. Posts: published only.                                                        |
| `url()`           | The `home` option converted to the language by `wpml_permalink`. `home_url()` already has the current language in WPML. |
| `queryLanguage()` | `all` for every language.                                                                                               |
| `inLanguage()`    | The `wpml_switch_language` action to the language, then back to the language before.                                    |

To test a project with WPML without its setup wizard, do what the wizard does, in a `wp eval-file` script:

```php
global $sitepress;

if (!$sitepress->get_setting('setup_complete')) {
    $setup = wpml_get_setup_instance();
    $setup->finish_step1('en');                            // the default language; the existing content gets it
    $setup->set_active_languages(['en', 'fr']);
    icl_set_setting('language_negotiation_type', 1, true); // the language in a folder
    $setup->finish_installation();
}
```

The framework end-to-end suite of the monorepo does this in `packages/starter/tests/framework-smoke/fixtures/wpml.php`. WPML is a paid plugin, so CI does not install it, and `WpmlTest` skips when the starter does not have it.

## Package translations

Each package that prints text to visitors ships its translations in its `languages/` directory, as `<domain>-<locale>.mo`:

| Package                   | Text domain    | Strings                                                        |
| ------------------------- | -------------- | -------------------------------------------------------------- |
| `studiometa/foehn`        | `foehn`        | The lazy section placeholder, the login error, the admin pages |
| `studiometa/foehn-places` | `foehn-places` | The templates of the place locator, the distances              |

`load_plugin_textdomain()` reads a path in the plugins directory, and a Composer package is in `vendor/`. So `Studiometa\Foehn\Translations\TextDomain` loads a `.mo` file with `load_textdomain()`, for the locale of the request, on `init`. A `<domain>-<locale>.l10n.php` file next to the `.mo` file, the faster format of WordPress 6.5, loads in the same way, with or without the `.mo` file. It loads one file: `WP_LANG_DIR/plugins/<domain>-<locale>.mo` or `.l10n.php` (`wp-content/languages/plugins/` by default) when this file is readable, and otherwise the file of the package. It loads it again on `change_locale`, because `switch_to_locale()` unloads every text domain. The framework registers the `foehn` domain. `PlacesHooks` registers `foehn-places`.

To change a string for one project, use the `gettext` filter. To translate a package into a language it does not ship, or to replace its translation, put a `<domain>-<locale>.mo` or `<domain>-<locale>.l10n.php` file in `WP_LANG_DIR/plugins/`. The package then loads this file, and not its own file. A string that this file does not translate stays in English.

In the monorepo, `scripts/translations.sh` writes the `.pot` file of each package and updates its `.po` and `.mo` files. It runs in Docker, so the host needs neither WP-CLI nor gettext:

```bash
scripts/translations.sh
```

WP-CLI reads the strings of the PHP classes. xgettext reads the strings of the Twig templates, as `packages/demo/theme/languages/update.sh` does for the theme of the demo. A new string gets an empty translation, or a guess marked `fuzzy`: translate it in the `.po` file, then run the script again. To add a language, copy `<domain>.pot` to `<domain>-<locale>.po`, set its `Language` and `Plural-Forms` headers, translate it, and run the script. A unit test of each package fails when a string of the `.pot` file has no French translation.
