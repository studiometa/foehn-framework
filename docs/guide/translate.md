# Translate

`studiometa/foehn-translate` translates a site on the server, with a local engine. No text leaves the server, and there is no API cost. The package has the `Translator` contract, two drivers, a translation memory in files, and the command that translates the strings of a theme.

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

| Property     | Type     | Default      | Description                                                                                                   |
| ------------ | -------- | ------------ | ------------------------------------------------------------------------------------------------------------- |
| `source`     | `string` | `'en'`       | The language code of the strings of the theme.                                                                |
| `languages`  | `array`  | `[]`         | The languages to translate into, by code: `['locale' => 'fr_FR', 'pair' => 'en-fr', 'driver' => 'bergamot']`. |
| `driver`     | `string` | `'bergamot'` | The driver of a language that does not name one: `bergamot`, or `fake`.                                       |
| `batchSize`  | `int`    | `50`         | The most texts that one call of the engine translates.                                                        |
| `timeBudget` | `int`    | `240`        | The seconds after which a command stops calling the engine. 0 is no limit.                                    |
| `directory`  | `string  | null`        | `null`                                                                                                        | The languages directory. `null` is `WP_LANG_DIR`. |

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

## Translation memory

The memory is one PHP file for each pair, `WP_LANG_DIR/foehn-translate/memory-<from>-<to>.php`. It returns an array. The key is `sha1(<format> NUL <source>)`, where the format is `text` or `html`. The value is `[translation, driver, version, date]`. The file is written to a temporary file and renamed, under a lock, and the OPcache entry is cleared. Commit these files, or keep them on a shared disk, to translate a text once.

A text with a tag or an entity goes to the engine as HTML, and the others as plain text.

## In tests

Set the `fake` driver in a language, and no engine is needed:

```php
return new TranslationConfig(languages: ['de' => ['locale' => 'de_DE', 'driver' => 'fake']]);
```
