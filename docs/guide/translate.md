# Translate

`studiometa/foehn-translate` translates a site on the server, with a local engine. No text leaves the server, and there is no API cost. The package has the `Translator` contract, two drivers, a translation memory in files, the command that translates the strings of a theme, and the commands that translate the posts, the terms, the options and the menus.

The engine of the `bergamot` driver is [Bergamot](/guide/bergamot), from `studiometa/foehn-bergamot`.

## Installation

```bash
composer require studiometa/foehn-translate studiometa/foehn-bergamot
```

The package requires the exact version of `studiometa/foehn`. Upgrade the packages together. `studiometa/foehn-bergamot` is a suggestion: install it for the `bergamot` driver, and list the language pairs that you need in its [configuration](/guide/bergamot#installation).

The hooks of the package are opt-in, as every hook class of Føhn (see [Hooks](/guide/hooks)). Add `TranslateHooks` to the hooks of the project:

```php
// app/foehn.config.php
use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Translate\Hooks\TranslateHooks;

return new FoehnConfig(hooks: [TranslateHooks::class]);
```

Without it, the commands, the cron job and the Twig helpers work, but these are lost:

- the filters that keep the meta of Føhn (and the ACF fields that Føhn translates) out of the meta that Polylang copies, so Polylang copies the digests of a source to its translations and the review states are wrong;
- the review tools of the admin (the column, the filter, "Mark as reviewed" and the box of the editor).

The commands `run`, `content`, `terms`, `menus`, `options` and `status` print a warning when `TranslateHooks` is not registered. Run `wp foehn discovery:clear` after you add it.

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
| `postStatus`     | `string`           | `'draft'`    | The status of a new translation of a post: `draft`, `pending`, `private` or `publish`.                        |
| `textDomains`    | `list<string>`     | `[]`         | The text domains of the strings. Empty is the text domain of the active theme.                                |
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

| Option              | Description                                                                                           |
| ------------------- | ----------------------------------------------------------------------------------------------------- |
| `--language=<code>` | Language codes of `TranslationConfig`, separated by commas. Default: all. `--locale` is the old name. |
| `--from-memory`     | Do not call the engine. Use only the translations that the memory has.                                |
| `--domain=<d>`      | The text domain. Default: the text domain of the active theme.                                        |

The command does these steps for each language:

1. It finds the strings of the text domain in the PHP classes (`__()`, `_e()`, `_x()`, `_n()`, `_nx()`, `esc_html__()` and the other functions of WordPress) and in the Twig templates of the theme. It reads only literal arguments. The Twig filter `value|plural('%d cat', '%d cats')` counts as `_n()`, with the text domain of the theme. The media (attachments) are not translated. The extraction is done once for all the languages.
2. It reads the translations that the theme ships (`languages/<domain>-<locale>.l10n.php` or `.mo`, or `languages/<locale>.l10n.php` or `.mo`). They are written by people, and they always win.
3. For each string that they do not cover, it looks in the translation memory, and then asks the translator, in batches.
4. It checks each translation (see [Checks](#checks)).
5. It writes `WP_LANG_DIR/themes/<domain>-<locale>.l10n.php`, then clears the OPcache entry of the file and the `translation_files` entry of the object cache.

WordPress loads the file of `WP_LANG_DIR` before the file of the theme, and loads one file for each text domain. So the new file has all the translations of the theme too, not only the machine translations.

The files are not committed. After a deploy, run `wp foehn-translate strings --from-memory`: it needs no engine. Run `wp foehn-translate strings` on a machine that has the engine, and copy `WP_LANG_DIR/foehn-translate/` to the servers that do not.

An unavailable engine is not an error. The command says `fr: skipped: <reason>` and goes on with the next language.

### Plural strings

The singular and the plural of `_n()` are two texts for the translator. The translation of the singular is the first form. The translation of the plural fills all the other forms. The file has as many forms as the `nplurals` of the language (French has 2). That is exact for a language with two forms. For a language with more forms (Russian, Polish), the extra forms read as the plural: add a human translation when the difference matters.

A form that has one placeholder goes to the engine with a sample number in its place: 1 for the singular and 2 for the plural. The engine then translates a real phrase ("1 minute read" and "2 minutes read"), and the two forms agree ("%d minute de lecture", "%d minutes de lecture"). Føhn puts the placeholder back in place of the number. When the two forms are the same text (`_n('%d series', '%d series')`), each form still gets its own number. When a form has no valid translation, the whole string stays in the source language and the run reports it: a string never has one form in each language.

### Context

A string with a context (`_x()`) is a different string from the same text without it. The key in the file is `context\4text`, as in a `.mo` file. The context does not go to the translator.

### Checks

A translation is kept only when it has the same placeholders and the same HTML tags as its source, in any order. The tags of emphasis (`<b>`, `<strong>`, `<i>`, `<em>`, `<u>`) can be there more or fewer times, when each one is closed: an engine that moves words cuts one `<strong>` in two. The checks look at:

- the placeholders `%s`, `%d`, `%1$s`, `%%` and `{name}`;
- the names of the tags, with their closing tags.

A translation that fails gets a second try: Føhn replaces each placeholder with a marker (`[[1]]`, `[[2]]`), which the engine keeps, and puts the placeholders back in the result. This also holds for the content. A translation that fails again is not kept in the memory or in the file. WordPress shows the source string. The command counts these as "rejected", and prints one line for each of them, with the text, the translation of the engine and the reason:

```text
de: kept in the source language: "See all %s" was translated as "Alle % ansehen", but the placeholders differ.
```

A person can then add the translation to the `.l10n.php` or `.mo` file of the theme: a human translation always wins.

**Placeholders in the content.** In the content, a placeholder (`{name}`, `%s`, `%1$s`) is hidden from the engine from the first try: Føhn sends a marker in its place, and puts the placeholder back in the result. The engine then never changes it. When the translation lost a marker, the text is rejected, because a second try would be the same.

**Texts that stay in the source language.** A run prints the texts that the checks rejected, with the reason, up to ten for each language, and `wp foehn-translate status` lists them all (up to 50 for each language). Føhn keeps the list in `kept-<from>-<to>.php`, next to the translation memory. A text leaves the list when the memory has a translation of it: a person wrote it, or a later run got a valid one.

```text
fr: 2 texts kept in the source language, because the translation of the engine failed the checks. Write their translation, or change the source text.
  "See all %s" (the placeholders differ)
```

### Change each translated text

The title of a post is translated, unless the filter `foehn/translate/title` returns `false` for its source, for example for the name of a person or the original title of a work:

```php
add_filter('foehn/translate/title', static fn(bool $translate, WP_Post $source): bool => $source->post_type !== 'person' && $translate, 10, 2);
```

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

## Translate the terms

```bash
wp foehn-translate terms [--taxonomy=<taxonomy>] [--language=<code>] [--limit=<n>]
```

The command translates the terms of the source language, in each taxonomy that Polylang translates, into each language of `TranslationConfig`. Run it before `content`: a new translation of a post gets the translated terms of its source. `run` does it in this order.

| Option              | Description                                                               |
| ------------------- | ------------------------------------------------------------------------- |
| `--taxonomy=<name>` | One taxonomy. Default: each translated taxonomy.                          |
| `--language=<code>` | Language codes of `TranslationConfig`, separated by commas. Default: all. |
| `--limit=<n>`       | The most translations to write in this run. Default: no limit.            |

Føhn writes each translation with `pll_insert_term()`:

- The name and the description are translated. The description is plain text, or HTML when it has tags.
- The slug comes from the translated name. When another term of the taxonomy has the same slug, Polylang makes it unique (it adds the language code), as it does for a person. That is the case when the translated name is the source name ("film" gives `film-fr`): the free Polylang does not share a slug between languages.
- The parent is the translation of the parent of the source. The parents are translated first. Polylang keeps the parents of the translations in step with the source.
- The term meta that Polylang copies (`pll_copy_term_metas`, which includes the keys of `wpml-config.xml` with `action="copy"`) are copied, and the keys with `action="translate"` (`pll_term_metas_to_export`) are translated, with their sub keys and their encoding, as the [fields of a post](#translated-fields).
- The default category is left out. Polylang makes one default category for each language.

A term has the same four [statuses](#status-of-the-translations) as a post. The digests (the name, the description and the translated meta) are in the term meta `_foehn_translate_source_digest`, `_foehn_translate_digest`, `_foehn_translate_ai_translated` and `_foehn_translate_fields`, and the keys are taken out of the term meta that Polylang copies (`pll_copy_term_metas`). A term that a person edited is never overwritten.

A post that was translated before its terms has no translated term. Polylang does not assign a new translated term to the translations of the posts, so the next `content` run does it: a translation that has no term in a taxonomy gets the translated terms of its source. It never replaces a term that a person chose. The run says "completed" for such a post, and counts it as updated.

## Translate the content

```bash
wp foehn-translate content [--post-type=<type>] [--language=<code>] [--limit=<n>] [--ids=<ids>]
```

The command translates the published posts of the source language into each language of `TranslationConfig`. Each translation is a post of its own, linked to its source, with the status `postStatus` (a draft by default), the post type and the author of its source, and the translation of the parent when there is one. With the default status, a person reviews the translation and publishes it. A translation gets a slug from its translated title, a draft too. When the slug is taken in another language, it ends with the language code (`silhouettes-fr`), and WordPress adds a number if needed. Føhn never changes a slug that a translation has. Set `postStatus: 'publish'` to publish the translations at once: a machine translation is then public before a person reads it. A translation is never more public than its source, and it gets the password and the date of its source.

| Option              | Description                                                               |
| ------------------- | ------------------------------------------------------------------------- |
| `--post-type=<t>`   | One post type. Default: each post type that Polylang translates.          |
| `--language=<code>` | Language codes of `TranslationConfig`, separated by commas. Default: all. |
| `--limit=<n>`       | The most translations to write in this run. Default: no limit.            |
| `--ids=<ids>`       | Only these posts, as a comma-separated list of ids.                       |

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

### What is copied

A new translation is complete, as a translation that Polylang creates from the admin. After Føhn links the translation, it runs the same copy as the "+" of the language box (`PLL_Sync_Tax::copy()` and `PLL_Sync_Post_Metas::copy()`):

- The terms of the source, in their translation when a translation exists. A term with no translation is not assigned. Run [`terms`](#translate-the-terms) first.
- The post format, the featured image (its translation when the media have translations), the page template and the menu order.
- The comment and ping status, and the date when the synchronization of the date is on in Polylang.
- The meta that Polylang copies: the public meta when Polylang is set to synchronize the meta, and the keys of `pll_copy_post_metas`, which include the keys of `wpml-config.xml` with `action="copy"`, `action="copy-once"` and `action="translate"`. A key with `action="ignore"` is not copied. The meta of Føhn (see [status](#status-of-the-translations)) are never copied.

The copy runs again when Føhn updates an outdated translation.

### Declare how each field is translated

A field says how it is translated, where the field is declared. Føhn writes `wpml-config.xml` from these declarations, so nobody writes the file by hand.

| Mode                             | What the translation gets                                                                     | Action in `wpml-config.xml` |
| -------------------------------- | --------------------------------------------------------------------------------------------- | --------------------------- |
| `TranslationMode::Translate`     | Its own value. Føhn translates the text again when the source changes.                        | `translate`                 |
| `TranslationMode::Copy`          | The value of the source, always.                                                              | `copy`                      |
| `TranslationMode::CopyOnce`      | The value of the source when the translation is created. After that, its own value.           | `copy-once`                 |
| `TranslationMode::Ignore`        | Nothing. The field is not copied and not translated.                                          | `ignore`                    |
| `TranslationMode::TranslateOnce` | The translated text of the source when the translation is created. After that, its own value. | `copy-once`                 |

`TranslateOnce` is a mode of Føhn: `wpml-config.xml` has no such action, so the file says `copy-once` and Føhn does the translation. Føhn translates the text only when it creates the translation. After that, the translation owns the field:

- A run never writes the field again, even when the source changed.
- A change of the field in the source does not make the translation `outdated`.
- A change of the field in the translation does not make the translation `edited`.
- The field is not in the digests of the [status](#status-of-the-translations).

**Post meta and term meta.** Add `translation` to `#[AsPostMeta]`. It works for `objectType: 'term'` too. Meta of users and comments are not translated, and Føhn reports a mode on them as a problem.

```php
use Studiometa\Foehn\Attributes\AsPostMeta;
use Studiometa\Foehn\Translations\TranslationMode;

#[AsPostType(name: 'project', singular: 'Project', plural: 'Projects')]
#[AsPostMeta(key: 'client', translation: TranslationMode::Translate)]
#[AsPostMeta(key: 'year', type: 'integer', translation: TranslationMode::Copy)]
final class Project extends Post {}
```

**ACF fields.** Add the setting `translation` to a field of `#[AsAcfFieldGroup]`. The value is the enum or its string (`'translate'`, `'copy'`, `'copy-once'`, `'ignore'`, `'translate-once'`). Føhn stores the string in the field. The setting works in groups, repeaters, flexible content layouts and fragments such as `ButtonLinkBuilder`.

```php
use Studiometa\Foehn\Attributes\AsAcfFieldGroup;
use Studiometa\Foehn\Translations\TranslationMode;

#[AsAcfFieldGroup(name: 'press', title: 'Press', location: ['post_type' => 'project'])]
final class PressFields implements AcfFieldGroupInterface
{
    public static function fields(): FieldsBuilder
    {
        $fields = new FieldsBuilder('press');
        $fields->addTextarea('press_quote', ['translation' => TranslationMode::Translate]);
        $fields->addImage('press_photo', ['translation' => 'copy']);

        return $fields;
    }
}
```

- A group field has no value. Its mode is the default of its sub fields.
- `#[AsAcfFieldGroup(translation: ...)]` is the default of the fields of the group that declare nothing. The mode of a group field wins over it for the sub fields of this group field. The sub fields of a repeater or of a flexible content are not changed by the mode of the repeater: this mode is for the structure.
- A field with no `translation` setting uses its `wpml_cf_preferences` (0 ignore, 1 copy, 2 translate, 3 copy once), so a project that already uses it does not change.
- Føhn reads the field groups from the classes that discovery found. The ACF plugin does not have to be active when you generate the file.
- A field group on an options page, on a block or on a user has no post meta, so it is not translated by this guide.

**Meta that a package registers.** The post type `place` of `studiometa/foehn-places` declares its address fields: the street, the postal code and the coordinates are `Copy`, the city and the country are `Translate`. The contact keys (`phone`, `email`, `website`) are registered only when `PlacesConfig::$contactFields` is on, so the package declares them with the filter `foehn/translation/fields`, which a project or a plugin can use for its own keys:

```php
add_filter('foehn/translation/fields', static fn(array $fields): array => [
    ...$fields,
    ['key' => 'badge', 'mode' => TranslationMode::Copy, 'subtype' => 'product'],
]);
```

#### Write wpml-config.xml

```bash
wp foehn-translate config           # write the file
wp foehn-translate config --check   # CI: exit 1 when the file is out of date
```

The command writes `wpml-config.xml` in the folder of the active theme. A project that is not a theme (for example a plugin or a file of `mu-plugins`) sets `TranslationConfig::$wpmlConfigFile` to the path of the file: Polylang reads `wpml-config.xml` in the active theme, its parent theme, the plugins and `mu-plugins`.

- The file starts with a comment: it is generated, nobody edits it, and the comment says how to write it again.
- The output is sorted and has the same content for the same declarations, so a change of the file is a change of a declaration. Commit the file.
- The file has `<custom-fields>` (post meta), `<custom-term-fields>` (term meta), `<custom-fields-texts>` and `<gutenberg-blocks>`. The title of an ACF link is in `<custom-fields-texts>`. The Føhn blocks are in `<gutenberg-blocks>`, with the attributes that are text (see [Translated blocks](#what-is-translated)).
- A field in a row of a repeater or of a flexible content has the number of its row in its meta key (`faq_0_question`), and the format has no wildcard. These fields are not in the file. Føhn handles them when it translates.
- A hand-written `wpml-config.base.xml` next to the file is merged in. Put in it what Føhn does not manage: `<admin-texts>`, `<shortcodes>`, entries of `<custom-fields>`. When a field is in the base file and is declared, the declaration wins and the command warns.
- `--check` does not write. It exits with status 1, prints the lines that differ and says how many, when the file is not what the declarations give. It fails when a field has no mode too.

**Fields with no mode.** The command lists the fields of `#[AsPostMeta]` and of ACF that have no mode, and the mode that fits their type. For ACF, it reads the field groups that classes declare, and it reads the ACF registry too: a field group that an editor saved in the admin, or that a plugin registers, is in the list. A field of the registry that has a `translation` setting or a `wpml_cf_preferences` key has its mode. A field group of an options page, of a block or of a user has no post meta or term meta, so it is not in the list. It never applies the suggestion. `--strict` (and `--check`) exit with status 1 when the list is not empty, so a new field must get a decision.

| Field type                                                                     | Suggested mode | Why                                                                                                                               |
| ------------------------------------------------------------------------------ | -------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| `text`, `textarea`, `wysiwyg`, a post meta with a text control                 | `Translate`    | A visitor reads a sentence.                                                                                                       |
| `number`, `range`, `true_false`, `select`, `radio`, `checkbox`, `button_group` | `Copy`         | The stored value is a key or a number, not a label.                                                                               |
| `date_picker`, `date_time_picker`, `time_picker`, `color_picker`               | `Copy`         | A date and a color do not change with the language.                                                                               |
| `email`, `url`, `oembed`                                                       | `Copy`         | The same address in each language.                                                                                                |
| `image`, `file`, `gallery`                                                     | `Copy`         | Føhn does not translate media: the translation shows the same files.                                                              |
| `link`                                                                         | `Translate`    | The title is text. The URL is kept: Føhn does not map the URL of an internal page to its translation.                             |
| `post_object`, `relationship`, `page_link`, `taxonomy`                         | `Copy`         | Polylang free does not map an ID to its translation, so the translation keeps the ID of the source. Mapping the IDs is for later. |
| `group`                                                                        | Its sub fields | A group has no value.                                                                                                             |
| `repeater`                                                                     | `Translate`    | A structured list, such as a FAQ or a list of specifications. The rows follow the source.                                         |
| `flexible_content`                                                             | No suggestion  | It is a choice, see below.                                                                                                        |

A field whose name is `id` or ends with `_id` (the name after the last `_*_` of a row, as in `rows_*_item_id`) has the suggestion `Copy`, whatever its type: it holds an identifier.

#### Repeaters and flexible content

`Translate` on a repeater or on a flexible content **mirrors** the structure. The rows and the layouts follow the source. The text of a row is translated again when the source changes. Only the sub fields that declare `Translate` are translated. The other sub fields are copied from the source (a sub field that declares `Copy`, or no mode at all, gets the value of the source). Use it when the page must stay the same in each language.

`TranslateOnce` on a flexible content, or on a field of a page builder, **hands the structure over** to the translation. Føhn copies and translates the rows when it creates the translation. After that, an editor can add, remove and reorder the layouts in the translation, and a change of the source does not reach it. Use it when the languages may differ, for example a page of sections where the German page can have other sections.

This is the same choice as the "Same fields across languages" and the "Different fields across languages" of WPML ACFML. Pick the first one for a FAQ, and the second one for a page builder. When you pick `TranslateOnce`, tell the editors that the translation does not follow the source after its creation.

When the mode of the container is `TranslateOnce` (or `CopyOnce`), the translation owns all its rows. A sub field that declares `Translate` is translated at creation and then owned, and a sub field that declares `Copy`, or no mode, is copied at creation and then owned. A row of the source is not the row of the translation after an editor moved it, so a run never writes in a row again. The same is true for the structure itself and for each field that is `CopyOnce`: Polylang copies them again at each run, and Føhn puts the translation's value back.

A group field has no value, but ACF needs its reference to read the group. Føhn copies the reference of a group that has a sub field with a mode, and the `_<field>_layout_meta` of a flexible content (the disabled and the renamed layouts of ACF Pro).

### Translated fields

`wpml-config.xml` is the file that Polylang reads. The [declarations](#declare-how-each-field-is-translated) of the fields write it, and a file that nobody generates still works: Føhn translates the keys that the file lists with `action="translate"`. When a field has a declaration and the file has an entry for it, the declaration wins. Polylang reads the file of the theme, the child theme, the plugins and the mu-plugins. A key with `action="translate"` is translated by Føhn:

```xml
<!-- theme/wpml-config.xml -->
<wpml-config>
    <custom-fields>
        <custom-field action="translate">location</custom-field>
        <custom-field action="translate">press_quote</custom-field>
        <custom-field action="translate" encoding="json">credits</custom-field>
        <custom-field action="translate">testimonials</custom-field>
        <custom-field action="copy">camera</custom-field>
        <custom-field action="copy">gallery</custom-field>
    </custom-fields>
    <custom-fields-texts>
        <key name="testimonials">
            <key name="author_role" />
        </key>
    </custom-fields-texts>
</wpml-config>
```

Føhn does not parse the file. For a field with no declaration, it reads the keys from the `pll_post_metas_to_export` filter and the encodings from the `pll_post_meta_encodings` filter, which Polylang fills from the file (a plugin can add keys to the same filters). The keys with a declaration come from the discovery data: this is how Føhn knows the mode `TranslateOnce`, which the file cannot say.

- A value that is a string is translated as it is. A value with HTML tags goes to the engine as HTML (a WYSIWYG field), and any other value as plain text.
- A value that is an array (WordPress serializes it) is translated by its string leaves. When `<custom-fields-texts>` names sub keys, only these sub keys are translated. When a value is a list of rows, the sub keys apply to each row.
- With `encoding="json"`, Føhn decodes the JSON, translates it as an array and encodes it again. Føhn skips a value with another encoding.
- Føhn never translates a value that is not a string, is numeric, is a URL, is an email address or is empty.

#### ACF

Polylang free has no ACF integration, but an ACF field is a post meta, so `wpml-config.xml` covers it. When ACF is active, Føhn reads the mode of each field in its field array: the `translation` setting (see [Declare how each field is translated](#declare-how-each-field-is-translated)), or the WPML setting `wpml_cf_preferences` when there is no `translation`. A field with `translation` set to `translate`, or with `wpml_cf_preferences` set to `2`, is translated, with no entry in `wpml-config.xml`. Føhn maps the name of the field to the meta key of ACF: `<group>_<sub>` for a group, and `<name>_<row>_<sub>` for each row of a repeater or a flexible content. The reference meta of ACF (`_<key>`) is copied to the translation, so that ACF reads the translated value as a field.

```php
acf_add_local_field_group([
    'key' => 'group_project',
    'title' => 'Project',
    'fields' => [
        ['key' => 'field_location', 'name' => 'location', 'type' => 'text', 'wpml_cf_preferences' => 2],
    ],
    'location' => [[['param' => 'post_type', 'operator' => '==', 'value' => 'project']]],
]);
```

A field that ACF translates is kept out of the meta that Polylang synchronizes (`pll_copy_post_metas`), so a translation never overwrites its source.

The translated fields are in the digests of the [status](#status-of-the-translations): a person who changes one of them makes the translation `edited`, and a change of a translated field of the source makes the translation `outdated`. The fields with the mode `TranslateOnce` are the exception: they are not in the digests.

Each text goes through the [checks](#checks) and the [translation memory](#translation-memory), so a text that is already translated costs no engine call. A text that fails a check stays in the source language, and the command says how many.

### Status of the translations

Føhn stores four meta on a translation that it wrote: `_foehn_translate_source_digest` (a digest of the title, the content, the excerpt and the translated fields of the source), `_foehn_translate_digest` (a digest of what Føhn wrote), `_foehn_translate_ai_translated` (`1`) and `_foehn_translate_fields` (the keys of the translated fields that are in the digest, as JSON). Three more meta serve the [review](#review-the-translations): `_foehn_translate_reviewed`, `_foehn_translate_review` and `_foehn_translate_segments` (the keys of the source segments that Føhn translated, as JSON, to [learn from an edit](#fix-a-translation-by-hand)). A translation that an earlier version wrote has no `_foehn_translate_fields`: its digest is the digest of the title, the content and the excerpt, and Føhn does not see it as edited. The keys are taken out of the meta that Polylang copies and synchronizes (`pll_copy_post_metas`). A post has one status for each language:

| Status         | Meaning                                                                                          | What `content` does              |
| -------------- | ------------------------------------------------------------------------------------------------ | -------------------------------- |
| `untranslated` | There is no translation, in any post status.                                                     | Creates it.                      |
| `translated`   | Føhn wrote the translation, and the source did not change since.                                 | Nothing.                         |
| `outdated`     | Føhn wrote the translation, and the source changed since.                                        | Updates it.                      |
| `edited`       | Føhn wrote the translation, and a person changed it. Its digest is not the one that Føhn stored. | Nothing. It never overwrites it. |
| `unmanaged`    | Føhn never wrote the translation: a person or another tool did. It has no digest of Føhn.        | Nothing. It never overwrites it. |

The lookup of a translation ignores the status of the post, so a run finds its own drafts. To get a new machine translation of an `edited` post, use `--retranslate` (see [Fix a translation by hand](#fix-a-translation-by-hand)) or delete the translation.

```bash
wp foehn-translate status [--post-type=<type>]
```

The command prints a table with the number of posts for each language and each status, and the ids of the outdated posts. It prints the same for the terms of each taxonomy, with a `taxonomy` column. It prints the menus too: one row for each theme location and language, with its status (see [Translate the menus](#translate-the-menus)). `--post-type` shows the posts only, and `--taxonomy=<name>` shows the terms only. Both hide the options and the menus. The options are one row for each kind (`string` or `setting`) and language.

## Translate the options

```bash
wp foehn-translate options [--language=<code>] [--limit=<n>]
```

The command translates the texts that a site keeps in options. It needs Polylang. There are two groups.

**The strings of Polylang** are the ones of "Languages > Translations": the site title, the tagline, the strings that themes and plugins register with `pll_register_string()`, the options that `wpml-config.xml` lists in `<admin-texts>`, and the titles and texts of widgets. The command reads the list with `PLL_Admin_Strings::get_strings()`, as the screen does. Under WP-CLI, Polylang runs its admin code, so `pll_register_string()` works. A string that a plugin registers on the `init` hook is in the list. A string that a plugin registers only in a screen of the admin is not. The date and time formats are not texts, so they are left out. A number, a URL and an email address are left out too. A text with HTML tags is translated as HTML.

Føhn translates a string only when it has no translation in the language, as Polylang Pro does. It saves the translation as the screen of Polylang does: with `PLL_MO`, in the term of the language, and the filter `pll_sanitize_string_translation` runs.

**The translatable settings** are the ones that a theme or a plugin declares with `Setting::string(translatable: true)` (see [Settings](/guide/settings-pages)). A setting with options (a select) or a value that is not text cannot be translatable, so Føhn never sees one. The command translates the value of the source language into the value of the language, and saves it with the sanitiser of the setting, as the settings page does. The code is in `Settings::translatable()`, `Settings::source()` and `Settings::store()`: it does not use the names of the options.

### What is never overwritten

Føhn keeps a record of what it wrote, with a digest of the translation:

- For a string of Polylang, the record is in the meta `_foehn_translate_strings` of the language term. A translation with another digest is "edited": Føhn wrote it and a person changed it. A translation with no record is "unmanaged": Føhn never wrote it. Føhn leaves both as they are. When the text of a string changes, it is a new string for Polylang. Polylang gives the site title and the options the translation of the old text. When Føhn wrote that translation and nobody changed it, the string is "outdated": Føhn translates the new text, and removes the old translation. A person's translation stays. Any other new string has no translation, so Føhn translates it.
- For a setting, the record is in the option `foehn_translate_settings`: the digest of the source and the digest of the translation, for each language. A setting that Føhn translated and nobody changed is translated again when its source changed ("outdated"). A setting with a translation that a person changed is "edited". A setting with a translation that Føhn never wrote is "unmanaged".

`status` counts the options by kind, language and status.

## Translate the menus

```bash
wp foehn-translate menus [--location=<location>] [--language=<code>] [--limit=<n>]
```

The command translates the menu of each theme location that has a menu in the source language, into each language of `TranslationConfig`. It does what the WPML mode "same structure as the default language" does. Run it after `content`, because the items point to the translated posts. `run` does it in this order. It needs Polylang.

For each location and language, Føhn makes a new menu, and gives it to the location in that language. Polylang keeps this in its option `nav_menus`, and Føhn writes it with the options of Polylang, as the screen of the menu locations does. The menu has the name of the source menu and the code of the language, for example "Main menu (de)". Føhn copies each item with `wp_update_nav_menu_item()`, and keeps the tree of the items and their order.

| Item of the source menu                                | Item of the translated menu                                                                                                                                          |
| ------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A post, a page or another post type                    | The translation of the post. The item is left out when the translation is not published. A post that has no language is kept.                                        |
| A term                                                 | The translation of the term. The item is left out when the term has no translation. A term that has no language is kept.                                             |
| A custom link to the home page                         | A link to the home page of the language.                                                                                                                             |
| A custom link to a page of the site                    | A link to the translation of the page, when it is published. The fragment (`#team`) is kept. The item is left out when the translation is a draft or does not exist. |
| A custom link to the archive of a translated post type | A link to the archive in the language, with the language that Polylang adds to the path.                                                                             |
| Another custom link                                    | The same URL.                                                                                                                                                        |
| The language switcher of Polylang                      | The same item, with its options.                                                                                                                                     |

The run warns about each item that is left out (`fr: menu header: the item "About" is left out, because its target has no published translation.`). When no item is left, Føhn does not write a menu: the location keeps the menu of the source language, and the summary counts the menu as "skipped". A menu whose items are the ones that Føhn would write is not written again, and the run counts it as up to date.

The locations of the theme are the ones that it registers with `register_nav_menus()`. A theme may register them on `admin_init`, which WP-CLI does not fire. Føhn then reads the locations that Polylang stores for the theme in its option `nav_menus`, and the locations that have a menu in WordPress.

An item that is left out takes its children with it. A later run puts it back when its target is published: the digest of the menu has the items that are in it, so a change of the published targets makes the menu "outdated". The title, the title attribute and the description of an item are translated, when the item has them. An item with no title of its own shows the title of its target, and that title is already translated, so Føhn leaves it empty. The classes, the link target and the XFN of an item are copied.

### Status of the menus

Føhn stores three meta on the menu that it wrote, as it does for a post: `_foehn_translate_source_digest` (a digest of the items of the source menu: their order, their texts, their target in the language, and the availability of this target), `_foehn_translate_digest` (a digest of the name and the items of the translated menu, as Føhn wrote it) and `_foehn_translate_ai_translated` (`1`). A menu has one status for each location and language:

| Status         | Meaning                                                                                                                                  | What `menus` does                |
| -------------- | ---------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------- |
| `untranslated` | The location has no menu in the language.                                                                                                | Creates it.                      |
| `translated`   | Føhn wrote the menu, and the source menu did not change since.                                                                           | Nothing.                         |
| `outdated`     | Føhn wrote the menu, and the source menu changed since: an item, its order, its text, or the translation or the publication of a target. | Builds the items again.          |
| `edited`       | A person changed what Føhn wrote (an item, its text, its order or the name of the menu). It has another digest.                          | Nothing. It never overwrites it. |
| `unmanaged`    | A person made the menu. It has no digest of Føhn.                                                                                        | Nothing. It never overwrites it. |

A menu that Føhn builds again keeps its term and its place in the location. The new items are saved before the old ones are deleted, so a failure keeps the old menu. To get a new machine translation of an `edited` menu, delete the menu: the location is then empty in that language.

### Block themes

A block theme keeps its menus in `wp_navigation` posts, with the Navigation block. Føhn does not translate them. Polylang does not translate them either: the post type `wp_navigation` has no language. Make one navigation for each language by hand.

## Review the translations

A site owner lets the machine translate the site, then reads the translations and fixes them. Føhn gives native WordPress tools for that. They work on the posts and the terms that Føhn translated. A translation that a person wrote has no review state, and the tools show nothing for it.

| State             | Meaning                                                                                               |
| ----------------- | ----------------------------------------------------------------------------------------------------- |
| `machine`         | The text is as the machine wrote it, and nobody approved it.                                          |
| `reviewed`        | A person approved the text of the machine, with no change.                                            |
| `edited`          | A person changed the text.                                                                            |
| `outdated`        | The source changed since, and nobody changed the translation.                                         |
| `edited_outdated` | A person changed the text, and the source changed since. A run never overwrites it: check it by hand. |

"Mark as reviewed" stores `_foehn_translate_reviewed`, the digest of the translation at that time. The translation is `reviewed` while its digest is that digest. When a person changes the text later, it becomes `edited`. When the source changes, a translation that is `reviewed` and not edited is `outdated`, and the next run translates it again. The new translation has no `_foehn_translate_reviewed`, so it is `machine` again: **it loses its review**. On a translation that is `edited_outdated`, "Mark as reviewed" means "I checked it against the new source": the translation keeps the change of the person, and it is `edited`.

### Fix a translation by hand

A person fixes a machine translation. Føhn learns from the fix, so the same text is never translated wrong again. This is the practice of translation memories (TMX and XLIFF tools): the memory works by segment, and a text that a person wrote wins over a text of a machine.

**Human entries.** An entry of the [translation memory](#translation-memory) has a driver. A fix is stored with the driver `human`. A write from a machine driver never replaces a `human` entry, and a read gives it before any engine call. The format of the file does not change: an old file is valid.

**Harvest.** Føhn reads a fix in these cases:

- A run (`run`, `content`, `terms`, `menus`, `options`, and the daily job) finds a translation of Føhn that a person changed (`edited` and `edited_outdated`).
- A person clicks "Mark as reviewed". The segments that the person approved become human entries too, even when they are the text of the machine.
- A person saves a post or a term that Føhn translated and that has a change. This one runs in the admin with `TranslateHooks`. It reads only the translations of Føhn that a person changed.

It reads these texts: for a post, the title, the content, the excerpt and the translated fields. For a term, the name, the description and the translated term meta. For a menu, the labels of the items. For the strings of Polylang and the settings of Føhn, the text. A post is cut in segments with the same segmenter as the translation (blocks and their attributes). The other texts are plain text or HTML, as the translation reads them.

Føhn pairs the segments of the source with the segments of the fix only when the structures are the same: the same number of segments, with the same formats, in the same order. When a person adds or removes a paragraph, Føhn learns nothing from that field, and a run says so (`nothing learned from post 12 content, because its structure is not the one of the source`). A pair is stored when its translation is not the one of the memory. A text that stayed in the source language, with no entry in the memory, is not stored: the checks of the translation rejected it, a person did not choose it.

The source can change before Føhn reads the fix. So Føhn stores, with each translation, the keys of the source segments that it translated (`_foehn_translate_segments`). A segment of the fix is paired with the segment of the source that has its key. A segment of the source that changed since has no pair. A menu, a setting and a post that has no stored keys are read only while their source did not change.

**Translate again.** A run never overwrites an `edited` translation, even when its source changed. To translate it again with the new source, and keep the fixes that still fit:

```bash
wp foehn-translate status --review
wp foehn-translate content --ids=<ids> --retranslate [--language=<code>]
wp foehn-translate terms --ids=<ids> --retranslate [--language=<code>]
```

`--ids` is required: translating again is a choice for each item. Føhn reads the fix first, then it translates the current source. A segment that did not change comes from the memory, with the text of the person. A segment that changed goes to the engine. The result is a machine translation again (`machine`): review it, and mark it as reviewed to keep it. `status --review` prints the command for each language that has an `edited_outdated` post or term.

Menus and options have no `--retranslate`. Their fixes go to the memory, and the text is the person's until the person removes it.

### In the admin

The review tools are in `TranslateHooks`. Add it to `FoehnConfig::$hooks` (see [Installation](#installation)). It keeps the meta of Føhn out of the meta that Polylang copies, registers the admin tools below and keeps the stored state up to date.

The command line and the Twig helpers below need no hook.

- The list table of each post type that Polylang translates has a "Translation" column, and a filter with the states "Machine", "Reviewed", "Edited" and "Outdated". "Edited" and "Outdated" include `edited_outdated`. The list tables of the translated taxonomies have the same column.
- A row action "Mark as reviewed" is on each translation that needs a person (`machine` or `edited_outdated`). It is a link with a nonce to `admin-post.php`, and it needs the capability to edit the post (`edit_post`) or the term (`edit_term`). The list table of posts has the same bulk action.
- The editor of a translation has a box "Machine translation" with its state and the same link.

The filter uses one meta query on `_foehn_translate_review`, the state that Føhn stores on each translation. A run, a save in the admin (a translation or its source, post or term) and "Mark as reviewed" keep it up to date, so the list table does not compute the digests of its rows. A change of the source or of the translation with no save hook (a direct `update_post_meta()` or SQL) is not seen until the translation is saved again or `wp foehn-translate status --review` runs. A translation that has no stored state (older than the review) is read once, when it shows in a column, and stored.

### On the command line

```bash
wp foehn-translate status --review [--language=<code>] [--post-type=<type>] [--taxonomy=<name>] [--format=<format>]
```

The command lists the translations that need a person: the machine translations that nobody approved, and the translations that a person changed and whose source changed since. Each item has one line, in a group (posts, terms, menus, options): the language, the type and the id, the title, the state and the edit link. The link is last, so that it can wrap in a narrow terminal. The `--retranslate` command is under the items that it fits.

```text
Posts (1)
  de  post 89  "Über"  edited and outdated  https://example.test/wp/wp-admin/post.php?post=89&action=edit
  To translate again with the edits of the person: wp foehn-translate content --ids=34 --language=de --retranslate
```

For a machine, `--format=json` (or `table`, `csv`, `yaml`, `count`) prints the items with the fields `type`, `language`, `id`, `title`, `review`, `edit`, `source` and `command`. A menu or a setting has no approval: the command lists it only when a person changed it and the source changed since. It stores the state of each post and term again on the way. For the posts and the terms that are `edited_outdated`, it prints the `--retranslate` command (see [Fix a translation by hand](#fix-a-translation-by-hand)).

### In the theme

`is_machine_translation()` tells whether a post is a translation of Føhn with the text of the machine: it is `machine`, or `outdated` and waits for the next run. It is false for a post that a person wrote, edited or reviewed.

```twig
{% if post is machine_translation %}
  <p>{{ __('This page was translated by a machine.', 'theme') }}</p>
{% endif %}
```

`is_machine_translation(post)` does the same as the test. `translation_review(post)` gives the state (`machine`, `reviewed`, `edited`, `outdated` or `edited_outdated`), or null. With no argument, they read the current post. In PHP, use the service `Studiometa\Foehn\Translate\Review\Reviews`: `isMachineTranslation($post)` and `review($post)`. A post is a `WP_Post`, a Timber post or an id.

## Run the translation

```bash
wp foehn-translate run [--language=<code>] [--time-limit=<seconds>]
```

The command translates the strings, then the terms, then the options, then the content, then the menus, with one time budget: `--time-limit`, or `timeBudget` of `TranslationConfig`. When the budget is spent, it stops after the current batch, and says so. The texts that were translated are in the memory, so the next run goes on from there. Run it from a system cron, for example each hour:

```bash
0 * * * * cd /var/www/site && wp foehn-translate run --time-limit=600
```

Only one run translates at a time. A run takes the `foehn_translate_lock` option, with the `INSERT IGNORE` pattern of the lock of `wp foehn migrate`, and a second run stops at once and says why. A lock older than 30 minutes is stale: the run that took it was killed, and the next run takes it over.

With WPML, `run` translates the strings and skips the content.

### Output

`--language` limits each command to some languages: `strings`, `terms`, `options`, `content`, `menus`, `run` and `status`. A run prints one line for each item that it wrote, with the language, the source item and the translation:

```text
de: post 34 "About" (page) created as post 89.
de: term 53 "News" (category) created as term 91.
de: menu header "Main menu" created as menu 12.
de: option string:blogname created.
de: post 34 "About" (page) updated in post 89.
```

A title is cut after 40 characters. At the end, the command prints one summary:

```text
Success: 51 created, 0 updated, 1 up to date, 3 edited by a person, 50 not managed by Føhn, 0 failed.
```

"Edited by a person" counts the translations that Føhn wrote and a person changed. "Not managed by Føhn" counts the translations that Føhn never wrote, such as the translations of a person. A run leaves both as they are.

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

The memory is one PHP file for each pair, `WP_LANG_DIR/foehn-translate/memory-<from>-<to>.php`. It returns an array. The key is `sha1(<format> NUL <source>)`, where the format is `text` or `html`. The value is `[translation, driver, version, date]`. A text that a person wrote or approved has the driver `human` (see [Fix a translation by hand](#fix-a-translation-by-hand)): the engines never replace it. The file is written to a temporary file and renamed, under a lock, and the OPcache entry is cleared. Commit these files, or keep them on a shared disk, to translate a text once.

A text with a tag or an entity goes to the engine as HTML, and the others as plain text.

## In tests

Set the `fake` driver in a language, and no engine is needed:

```php
return new TranslationConfig(languages: ['de' => ['locale' => 'de_DE', 'driver' => 'fake']]);
```
