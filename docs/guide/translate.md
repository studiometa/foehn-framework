# Translate

`studiometa/foehn-translate` translates a site on the server, with a local engine. No text leaves the server, and there is no API cost. The package has the `Translator` contract, two drivers, a translation memory in files, the command that translates the strings of a theme, and the commands that translate the posts.

The engine of the `bergamot` driver is [Bergamot](/guide/bergamot), from `studiometa/foehn-bergamot`.

## Installation

```bash
composer require studiometa/foehn-translate studiometa/foehn-bergamot
```

The package requires the exact version of `studiometa/foehn`. Upgrade the packages together. `studiometa/foehn-bergamot` is a suggestion: install it for the `bergamot` driver, and list the language pairs that you need in its [configuration](/guide/bergamot#installation).

## Configuration

Add `app/translation.config.php`. See [TranslationConfig](#translationconfig).

```php
<?php
// app/translation.config.php

use Studiometa\Foehn\Translate\Config\TranslationConfig;

return new TranslationConfig(source: 'en', languages: [
    'fr' => ['locale' => 'fr_FR'],
    'de' => ['locale' => 'de_DE'],
]);
```

Each language has a code, a WordPress locale, an engine pair and a driver. The pair is `<source>-<code>` (`en-fr`) when you do not give it. The driver is `bergamot` when you do not give it.

### TranslationConfig

| Property         | Type               | Default      | Description                                                                                                   |
| ---------------- | ------------------ | ------------ | ------------------------------------------------------------------------------------------------------------- |
| `source`         | `string`           | `'en'`       | The language code of the strings of the theme.                                                                |
| `languages`      | `array`            | `[]`         | The languages to translate into, by code: `['locale' => 'fr_FR', 'pair' => 'en-fr', 'driver' => 'bergamot']`. |
| `driver`         | `string`           | `'bergamot'` | The driver of a language that does not name one: `bergamot`, or `fake`.                                       |
| `batchSize`      | `int`              | `50`         | The most texts that one call of the engine translates.                                                        |
| `timeBudget`     | `int`              | `240`        | The seconds after which a command stops calling the engine. 0 is no limit.                                    |
| `directory`      | `string` or `null` | `null`       | The languages directory. `null` is `WP_LANG_DIR`.                                                             |
| `postStatus`     | `string`           | `'draft'`    | The status of a new translation of a post: `draft`, `pending` or `private`.                                   |
| `cron`           | `bool`             | `false`      | Run [the daily job](#daily-job).                                                                              |
| `cronTimeBudget` | `int`              | `20`         | The seconds that the daily job may use.                                                                       |

## Drivers

| Driver     | What it does                                                                                                                             |
| ---------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| `bergamot` | The local engine. Without `studiometa/foehn-bergamot`, its binary or the models of the pair, the language is "skipped", with the reason. |
| `fake`     | For tests. It puts the language before each text: `[fr] Hello`. Tags and placeholders stay.                                              |

A driver implements `Studiometa\Foehn\Translate\Contracts\Translator`: `translate()`, `name()` and `version()`. The memory keeps the name and the version with each translation.

## Translate the strings of the theme

```bash
wp foehn-translate strings
```

| Option            | Description                                                            |
| ----------------- | ---------------------------------------------------------------------- |
| `--locale=<code>` | One language code of `TranslationConfig`. Default: all.                |
| `--from-memory`   | Do not call the engine. Use only the translations that the memory has. |
| `--domain=<d>`    | The text domain. Default: the text domain of the active theme.         |

The command does these steps for each language:

1. It finds the strings of the text domain in the PHP classes (`__()`, `_e()`, `_x()`, `_n()`, `_nx()`, `esc_html__()` and the other functions of WordPress) and in the Twig templates of the theme. It reads only literal arguments. The extraction is done once for all the languages.
2. It reads the translations that the theme ships (`languages/<domain>-<locale>.l10n.php` or `.mo`, or `languages/<locale>.l10n.php` or `.mo`). They are written by people, and they always win.
3. For each string that they do not cover, it looks in the translation memory, and then asks the translator, in batches.
4. It checks each translation (see [Checks](#checks)).
5. It writes `WP_LANG_DIR/themes/<domain>-<locale>.l10n.php`, then clears the OPcache entry of the file and the `translation_files` entry of the object cache.

WordPress loads the file of `WP_LANG_DIR` before the file of the theme, and loads one file for each text domain. So the new file has all the translations of the theme too, not only the machine translations.

The files are not committed. After a deploy, run `wp foehn-translate strings --from-memory`: it needs no engine. Run `wp foehn-translate strings` on a machine that has the engine, and copy `WP_LANG_DIR/foehn-translate/` to the servers that do not.

An unavailable engine is not an error. The command says `fr: skipped: <reason>` and goes on with the next language.

### Plural strings

The singular and the plural of `_n()` are two texts for the translator. The translation of the singular is the first form. The translation of the plural fills all the other forms. That is exact for a language with two forms. For a language with more forms (Russian, Polish), the extra forms read as the plural: add a human translation when the difference matters.

### Context

A string with a context (`_x()`) is a different string from the same text without it. The key in the file is `context\4text`, as in a `.mo` file. The context does not go to the translator.

### Checks

A translation is kept only when it has the same placeholders and the same HTML tags as its source, in any order:

- the placeholders `%s`, `%d`, `%1$s`, `%%` and `{name}`;
- the names of the tags, with their closing tags.

A translation that fails is not kept in the memory or in the file. WordPress shows the source string. The command counts these as "rejected".

### Change each translated text

Føhn applies the WordPress filter `foehn/translate/text` to each translated text, for the strings and for the content, before it writes the text. The filter gets the text and the target language code. The text can hold HTML. It also comes from the translation memory, so a person's fix goes through the filter too. Føhn has no rule for a language: a theme adds its own.

For example, this code puts a narrow no-break space (U+202F) before `;` in French, outside the tags:

```php
add_filter('foehn/translate/text', static function (string $text, string $language): string {
    if (!str_starts_with($language, 'fr')) {
        return $text;
    }

    return preg_replace('/ ?;(?![^<]*>)/u', "\u{202F};", $text) ?? $text;
}, 10, 2);
```

## Translate the content

```bash
wp foehn-translate content [--post-type=<type>] [--language=<code>] [--limit=<n>] [--ids=<ids>]
```

The command translates the published posts of the source language into each language of `TranslationConfig`. Each translation is a post of its own, linked to its source, with the status `postStatus` (a draft by default), the post type and the author of its source, and the translation of the parent when there is one. A person reviews it and publishes it.

| Option              | Description                                                    |
| ------------------- | -------------------------------------------------------------- |
| `--post-type=<t>`   | One post type. Default: each translated public post type.      |
| `--language=<code>` | One language code of `TranslationConfig`. Default: all.        |
| `--limit=<n>`       | The most translations to write in this run. Default: no limit. |
| `--ids=<ids>`       | Only these posts, as a comma-separated list of ids.            |

### Polylang is required

Føhn writes translations through the `MultilingualWriter` of [Polylang](/guide/polylang). With WPML, or with no multilingual plugin, the content commands stop with a message that says so. `wp foehn-translate strings` does not need a plugin.

### What is translated

- The title and the excerpt, as plain text.
- The content, through `parse_blocks()` and `serialize_blocks()`.
- A Føhn block: its attributes with the `text` or `textarea` control are plain text, and those with the `richtext` control are HTML. An attribute with `'translatable' => false` is not translated. See [Native Blocks](/guide/native-blocks).
- A core block of this list: `core/paragraph`, `core/heading`, `core/list`, `core/list-item`, `core/quote`, `core/button` and `core/image`. Each part of its HTML that has text goes to the engine as HTML, and the `alt` of an image as text. The void tags (`<br>` or `<br/>`) and the white space around a part keep the form of the source, so the block is the same block when it is parsed again.
- A freeform block: the HTML outside the block comments, for example the content of a post that uses the classic editor. Each part that has text goes to the engine as HTML.
- Any other block is copied as it is.

The engine reads characters, not entities. Føhn decodes the entities of a text before it goes to the engine (`visitor&#8217;s` becomes `visitor’s`, `&nbsp;` becomes a no-break space). The four entities that HTML needs stay as they are: `&amp;`, `&lt;`, `&gt;` and `&quot;`.

Each text goes through the [checks](#checks) and the [translation memory](#translation-memory), so a text that is already translated costs no engine call. A text that fails a check stays in the source language, and the command says how many.

### Status of the translations

Føhn stores three meta on a translation that it wrote: `_foehn_translate_source_digest` (a digest of the title, the content and the excerpt of the source), `_foehn_translate_digest` (a digest of what Føhn wrote) and `_foehn_translate_ai_translated` (`1`). The keys are taken out of the meta that Polylang copies and synchronizes (`pll_copy_post_metas`). A post has one status for each language:

| Status         | Meaning                                                                                                                 | What `content` does              |
| -------------- | ----------------------------------------------------------------------------------------------------------------------- | -------------------------------- |
| `untranslated` | There is no translation, in any post status.                                                                            | Creates it.                      |
| `translated`   | Føhn wrote the translation, and the source did not change since.                                                        | Nothing.                         |
| `outdated`     | Føhn wrote the translation, and the source changed since.                                                               | Updates it.                      |
| `edited`       | A person wrote the translation, or changed what Føhn wrote. Its digest is not the one that Føhn stored, or it has none. | Nothing. It never overwrites it. |

The lookup of a translation ignores the status of the post, so a run finds its own drafts. To get a new machine translation of an `edited` post, delete the translation.

```bash
wp foehn-translate status [--post-type=<type>]
```

The command prints a table with the number of posts for each language and each status, and the ids of the outdated posts.

## Run the translation

```bash
wp foehn-translate run [--time-limit=<seconds>]
```

The command translates the strings, then the content, with one time budget: `--time-limit`, or `timeBudget` of `TranslationConfig`. When the budget is spent, it stops after the current batch, and says so. The texts that were translated are in the memory, so the next run goes on from there. Run it from a system cron, for example each hour:

```bash
0 * * * * cd /var/www/site && wp foehn-translate run --time-limit=600
```

Only one run translates at a time. A run takes the `foehn_translate_lock` option, with the `INSERT IGNORE` pattern of the lock of `wp foehn migrate`, and a second run stops at once and says why. A lock older than 30 minutes is stale: the run that took it was killed, and the next run takes it over.

With WPML, `run` translates the strings and skips the content.

### Daily job

A site with no system cron can use the daily job. It is an [`#[AsCron]`](/guide/cron) job of the package, and it does nothing unless `cron` is on:

```php
return new TranslationConfig(
    source: 'en',
    languages: ['fr' => ['locale' => 'fr_FR']],
    cron: true,
    cronTimeBudget: 20,
);
```

The job does what `run` does, for `cronTimeBudget` seconds. It is short, so that a web request that triggers Action Scheduler is not slow: it translates a few posts each day.

## Translation memory

The memory is one PHP file for each pair, `WP_LANG_DIR/foehn-translate/memory-<from>-<to>.php`. It returns an array. The key is `sha1(<format> NUL <source>)`, where the format is `text` or `html`. The value is `[translation, driver, version, date]`. The file is written to a temporary file and renamed, under a lock, and the OPcache entry is cleared. Commit these files, or keep them on a shared disk, to translate a text once.

A text with a tag or an entity goes to the engine as HTML, and the others as plain text.

## In tests

Set the `fake` driver in a language, and no engine is needed:

```php
return new TranslationConfig(languages: ['de' => ['locale' => 'de_DE', 'driver' => 'fake']]);
```