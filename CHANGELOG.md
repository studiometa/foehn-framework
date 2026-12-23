# Changelog

All notable changes to this project will be documented in this file. Each pull request adds a fragment in `.changelog/`; the Release workflow folds them in here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 0.15.9 - 2026-12-23

### Changed

- The documentation moved to <https://foehn.studiometa.dev> and the demo to <https://foehn-demo.studiometa.dev>. The links in the READMEs, the skills, the `composer.json` and `package.json` files and the starter point to the new domains. The old URLs redirect to the same pages. ([#589])

[#589]: https://github.com/studiometa/foehn-framework/pull/589

## 0.15.8 - 2026-12-23

### Fixed

- `cache:warm`, and the warm-up after a full flush, warm the pages of every language on a site with Polylang, not only the home page: the core sitemap is read over HTTP ([#587])
- `cache:warm` shows a warning when the sitemap gives no URL other than the home page ([#587])

[#587]: https://github.com/studiometa/foehn-framework/pull/587

## 0.15.7 - 2026-12-23

### Fixed

- The deploy script of the demo ran `php vendor/bin/wp`. This file is a shell script, so PHP printed it and reported a success: no migration, translation, cache or verification step ran. It now runs `vendor/bin/wp` directly, with the PHP of the site in `WP_CLI_PHP`. The scheduled job of `site.json` had the same command. ([#586])

[#586]: https://github.com/studiometa/foehn-framework/pull/586

## 0.15.6 - 2026-12-23

### Added

- The filter `foehn/translate/title` keeps the title of a source post in its translations when it returns `false`, for a title that is a name or the original title of a work. ([#585])
- `TranslationConfig::$textDomains` names the text domains that `wp foehn-translate strings` and `run` translate, for a theme whose strings are not in its own text domain. ([#585])
- `wp foehn-translate strings` warns when the filter `translation_file_format` asks for `.mo` files for a text domain: WordPress then does not read the files of the command. ([#585])

### Fixed

- A text where the engine cut a `<strong>`, an `<em>` or another tag of emphasis in two is translated. It stayed in the source language. ([#585])
- A color code, a URL or an email address that is a whole text, like the description of a term used as its color, is no longer given to the engine, which could damage it. ([#585])
- A translation made with Polylang gets the terms of the taxonomies that are not translated. It had none of them. ([#585])
- A theme string with an entity such as `&thinsp;` showed `&thinsp;` as text once translated. ([#585])
- A long HTML text whose tags the engine changed stayed in the source language as a whole. It is now translated line by line and block by block, and only a piece that fails stays in the source language. ([#585])
- With `postStatus: 'publish'`, a translation is never more public than its source: a translation of a draft, private or scheduled post keeps that status. ([#585])
- A translation gets the password and the date of its source. A translation of a password-protected post was public, and each new translation was dated on the day of the run. ([#585])
- Fixed a rewrite rule of `#[AsRewriteRule]` being a 404 under the language prefix of Polylang. ([#585])
- Fixed `home_url()` of the theme and of Timber going to the default language with Polylang, when the theme is a symbolic link. ([#585])
- A translation that lost all the words of its source, and kept only its placeholders, is not kept. ([#585])
- An HTML text that the engine broke because of the `<span>` tags of a paste (only `data-*` or font attributes) is translated without them. ([#585])
- A translated term gets the ACF references of the term meta that Polylang copies, so `get_fields()` reads them. ([#585])
- A post whose ACF field groups no longer match it, for example because it has no term of their rule, kept the text of those fields in the source language. The fields that the post has a value of are translated too. ([#585])

[#585]: https://github.com/studiometa/foehn-framework/pull/585

## 0.15.5 - 2026-12-22

### Added

- `studiometa/foehn-translate` applies the `foehn/translate/text` filter to each translated text of the strings and the content. ([#559])
- `studiometa/foehn-translate` gives a machine translation what Polylang copies when a person adds one: the terms that have a translation, the post format, the featured image, the page template, the menu order, the date and the meta that Polylang copies. ([#560])
- `studiometa/foehn-translate` translates the post meta that `wpml-config.xml` marks `action="translate"` (with sub keys and the `json` encoding), and the ACF fields with `wpml_cf_preferences` set to 2. ([#560])
- `studiometa/foehn-translate` includes each translatable field in the digests of a translation, also an empty or unchanged one, so a person who edits one of them makes the translation "edited". ([#560])
- `TranslationConfig` accepts `postStatus: 'publish'`. ([#560])
- `MultilingualWriter` has a `copyPost()` method, that the Polylang adapter implements. ([#560])
- `wp foehn-translate terms` translates the terms of the taxonomies that Polylang translates (name, description, parent and the term meta that `wpml-config.xml` marks `translate`) into linked terms, with the same statuses and digests as posts. ([#561])
- `wp foehn-translate run` translates the terms before the content, and `wp foehn-translate status` shows the terms by taxonomy and language. ([#561])
- `wp foehn-translate content` gives a translation that was written before its terms the translated terms of its source. ([#561])
- `MultilingualWriter` has the methods `insertTerm()`, `copyTerm()` and `copyMissingTerms()`, that the Polylang adapter implements. ([#561])
- `wp foehn-translate menus` translates the navigation menu of each theme location with Polylang, with the structure of the source menu: the items point to the translated posts and terms, an item with no published translation is left out, and the texts and the custom links are translated (a link to the home page keeps its query and its fragment). ([#562])
- A menu that a person made or changed is never overwritten. Føhn stores digests on the menu that it wrote, and builds it again only when the source menu changed. ([#562])
- `wp foehn-translate run` translates the menus after the content, and `wp foehn-translate status` shows the menus by location and language. ([#562])
- `MultilingualWriter` has the methods `menu()`, `setMenu()` and `urlIn()`, that the Polylang adapter implements. ([#562])
- `wp foehn-translate options` translates the strings of Polylang (the site title, the tagline, the strings of themes and plugins and the options of `wpml-config.xml`) and the translatable settings of Føhn. ([#563])
- A string that has a translation is never changed, a setting that a person changed is never overwritten, and a setting that Føhn translated is translated again when its source changed. ([#563])
- `wp foehn-translate run` translates the options after the terms, and `wp foehn-translate status` counts them. ([#563])
- `Settings::translatable()`, `Settings::source()` and `Settings::store()` list, read and write the translatable settings without the names of their options. ([#563])
- A person fixes a machine translation, and the translation memory learns from the fix. The memory has human entries (driver `human`) that win over the machine entries, and a machine driver never replaces them. The file format does not change. ([#565])
- A run, `wp foehn-translate` or the daily job, reads the translations of posts, terms, menus, Polylang strings and settings that a person changed. It pairs the source and the translation by segment, and stores each fix as a human entry. It learns nothing from a field whose structure is not the one of the source, and says so. ([#565])
- "Mark as reviewed" stores the approved segments as human entries. A save in the admin of a translation that a person changed does the same. ([#565])
- `wp foehn-translate content --ids=<ids> --retranslate` and `terms --ids=<ids> --retranslate` translate again an edited post or term with its current source. The segments that did not change keep the text of the person. The new translation is a machine translation to review. ([#565])
- `wp foehn-translate terms` has a `--ids` option. ([#565])
- `wp foehn-translate status --review` prints the `--retranslate` command for the posts and terms that a person changed and whose source changed since. ([#565])
- The list tables of translated post types and taxonomies have a "Translation" column with the review state of a translation of Føhn: machine, reviewed, edited, outdated, or edited and outdated. ([#564])
- The list table of posts has a filter on the review state, a "Mark as reviewed" row action and bulk action, and a box in the editor. The list tables of terms have the row action. ([#564])
- `TranslateHooks` holds every WordPress hook of `studiometa/foehn-translate`. Add `TranslateHooks::class` to `FoehnConfig::hooks`: Føhn does not discover the hooks of a package, so without it Polylang copies the meta of Føhn to the translations and the review tools do not run. ([#564])
- `wp foehn-translate run`, `content`, `terms`, `menus`, `options` and `status` warn when `TranslateHooks` is not in `FoehnConfig::hooks`. ([#564])
- `wp foehn-translate status --review` lists the translations that need a person, with their ids, titles and edit links. ([#564])
- `is_machine_translation(post)` and `translation_review(post)` in Twig, the test `machine_translation`, and `Reviews::isMachineTranslation()` in PHP tell a theme whether a post is a machine translation that nobody reviewed or edited. ([#564])
- The demo has German as a third language. `studiometa/foehn-translate` and `studiometa/foehn-bergamot` translate it by machine (strings, terms, posts with their fields, menus and settings) and publish it at once. Each German page has a notice, and French stays the translation of a person. ([#566])
- The migration `AddGermanLanguage` of the demo adds the German language to a site that has English and French, and changes no content. ([#566])
- `database/restore.sh` of the demo translates the site into German after the restore. `--no-translate` skips it. ([#566])
- The deploy script of the demo runs `wp foehn-translate run`, and a failed translation does not fail the deploy. ([#566])
- The CI job of the demo translates the site and tests the German pages with `tests/smoke/german.sh`. ([#566])
- `wp foehn-translate run` and `wp foehn-translate status` take `--language`, as the other commands do. `wp foehn-translate strings` takes `--language` too, and keeps `--locale` as its old name. ([#568])
- `wp foehn-translate status --review` prints one line for each item, in groups, with the edit link last. `--format=json`, `table`, `csv`, `yaml` and `count` print the items for a machine. ([#568])
- A run says which strings the validation rejected, with the translation of the engine and the reason. ([#568])
- The status tables have a column `unmanaged`, and the summary of a run counts "not managed by Føhn". ([#568])
- A field says how it is translated: `#[AsPostMeta(translation: ...)]` for post meta and term meta, and the setting `translation` for an ACF field. The modes are in the enum `TranslationMode`: `Translate`, `Copy`, `CopyOnce`, `Ignore` and `TranslateOnce`. ([#569])
- `wp foehn-translate config` writes `wpml-config.xml` from these declarations, merges a hand-written `wpml-config.base.xml`, lists the fields that have no mode, and has `--check` and `--strict` for CI. The path is `TranslationConfig::$wpmlConfigFile`. ([#569])
- The mode `TranslateOnce` translates a field when the translation is created, and then the translation owns it: a run does not write it again and a change of the source does not make the translation outdated. ([#569])
- A repeater with the mode `Translate` mirrors its rows in each translation, and its sub fields with no mode are copied. ([#569])
- A flexible content or a repeater with the mode `TranslateOnce` or `CopyOnce` is owned with all its rows, and so is each field that is copied once: a run does not write them again, whatever the mode of a sub field. Føhn copies the reference of an ACF group and the disabled layouts of an ACF Pro flexible content. ([#569])
- The `ButtonLinkBuilder` fragment says how its fields are translated: the link is translated (its title), the style and the size are copied. ([#569])
- The filter `foehn/translation/fields` gives the declarations of a package for meta that an attribute cannot declare. ([#569])
- `wp foehn-translate config --check` reads the ACF registry too: the fields of a field group that no class declares are in the list of the fields that have no mode. ([#578])
- A run names the texts that stay in the source language, with the reason, and `wp foehn-translate status` lists them, so that a person can write their translation. ([#578])

### Changed

- A translation that was reviewed loses its review when its source changes and the next run translates it again. ([#564])
- A run names each item that it wrote: `de: post 34 "About" (page) created as post 89.` ([#568])
- Føhn reads the translated fields from these declarations first, and from Polylang (a hand-written `wpml-config.xml`) for the fields that have none. ([#569])
- A custom menu link to a page of the site is left out of a translated menu when the page has no published translation, as a menu item that points to the page is. The menu has the item again when the translation is published. ([#570])

### Fixed

- `studiometa/foehn-bergamot` writes the model files of a language pair as relative names in its `config.yml`, so the engine still finds them when PHP runs at another path than Composer: in a container, or after a build copies the project to a server. Run `composer install` again to write the new file. ([#558])
- `studiometa/foehn-translate` translates the HTML of freeform blocks (HTML outside the block comments). ([#559])
- `studiometa/foehn-translate` decodes HTML entities such as `&#8217;` and `&nbsp;` before the engine reads a text, so they no longer break the translation. ([#559])
- `wp foehn-translate run` and the daily job translate the post types that the multilingual plugin translates, also when they are not public. The media are not translated. ([#566])
- A plural written as the Twig filter `value|plural('%d series', '%d series')` is in the `.l10n.php` file of the strings, also when its singular and its plural are the same text. ([#566])
- The demo translates a new French string by machine when its `fr_FR.mo` file does not have it. ([#566])
- `wp foehn-translate run --language=de` translates only German. Before, it translated each language of the config. ([#568])
- A translation that Føhn never wrote is counted as "not managed by Føhn", not as "edited by a person". ([#568])
- `--retranslate` never translates again a translation that Føhn did not write. It skips it and says so. It translates again only a translation that a person changed. ([#568])
- The two forms of a plural string are translated with a sample number, so that they agree and none stays in the source language. A string with a rejected form stays untranslated, and a string has as many forms as the language. ([#570])
- A translation that loses a placeholder gets a second try with markers in place of the placeholders, before it is rejected. ([#570])
- A translation of a post gets a slug from its translated title, a draft too, and the slug ends with the language code when it is taken. ([#570])
- A source text that has only digits no longer fails the translation memory with a TypeError. ([#578])
- ACF field groups that a page template, a taxonomy or a post ID places are found, because the lookup of the groups gets the post ID, the status and the template of the post. ([#578])
- `wp foehn-translate menus` finds the locations of a theme that registers them on `admin_init`: it reads the locations in the option `nav_menus` of Polylang and the locations that have a menu. ([#578])
- A menu with only items that point to a draft is not written as an empty menu: the run warns about each item that is left out, and counts the menu as skipped. ([#578])
- A menu that has the items that Føhn would write is not written again, and the run no longer says "updated" for it at each run. ([#578])
- A placeholder (`{name}`, `%s`, `%1$s`) of a segment of the content is hidden from the engine from the first try, and a translation that lost one is rejected. ([#578])
- The ConfigLoader and the `foehn-bergamot` runner find a package that Composer installed outside `vendor/` (a path repository), from the installed data of Composer. ([#578])

[#558]: https://github.com/studiometa/foehn-framework/pull/558
[#559]: https://github.com/studiometa/foehn-framework/pull/559
[#560]: https://github.com/studiometa/foehn-framework/pull/560
[#561]: https://github.com/studiometa/foehn-framework/pull/561
[#562]: https://github.com/studiometa/foehn-framework/pull/562
[#563]: https://github.com/studiometa/foehn-framework/pull/563
[#564]: https://github.com/studiometa/foehn-framework/pull/564
[#565]: https://github.com/studiometa/foehn-framework/pull/565
[#566]: https://github.com/studiometa/foehn-framework/pull/566
[#568]: https://github.com/studiometa/foehn-framework/pull/568
[#569]: https://github.com/studiometa/foehn-framework/pull/569
[#570]: https://github.com/studiometa/foehn-framework/pull/570
[#578]: https://github.com/studiometa/foehn-framework/pull/578

## 0.15.4 - 2026-12-17

### Security

- The root project, the starter and the demo require `nette/php-generator` 4.2.5, which fixes an advisory that blocked `composer install` (untrusted input printed as code). It is still aliased as 4.2.1 for `tempest/generation`. ([#572])

[#572]: https://github.com/studiometa/foehn-framework/pull/572

## 0.15.3 - 2026-12-16

### Changed

- The Bergamot engine is the release `bergamot-engine-1`: `composer install` downloads this binary. ([#557])

[#557]: https://github.com/studiometa/foehn-framework/pull/557

## 0.15.2 - 2026-12-16

### Added

- New package `studiometa/foehn-bergamot`: a Composer plugin that downloads a static Bergamot translation engine and its models into `vendor/`, and a `Bergamot` class that translates texts and HTML with it. List the pairs in `extra.foehn-bergamot.languages` and allow the plugin in `allow-plugins`. The engine release is not published yet: until then the plugin writes a warning and downloads nothing. ([#553])
- `TextDomain` also loads `<domain>-<locale>.l10n.php` files, from `WP_LANG_DIR/plugins/` first and then from the package. ([#552])
- `Multilingual::allTranslations()` gives the translations of a post or a term whatever their status. `translations()` still gives the published ones. A project that implements `Multilingual` itself must add the method. ([#552])
- The `MultilingualWriter` contract and the `multilingualWriter()` helper set the language of a post or a term and link translations. Only Polylang implements it. ([#552])
- Block attributes with the `text`, `textarea` or `richtext` control are translatable. Set `'translatable' => false` to opt out. `BlockAttributeSchema::translatableAttributes()` lists them. ([#552])
- `wp foehn-translate content` translates the title, the excerpt and the blocks of the published posts into a draft for each language of `TranslationConfig`, with Polylang. It translates the `text`, `textarea` and `richtext` attributes of Føhn blocks, and the text and the image `alt` of the core paragraph, heading, list, quote, button and image blocks. Other blocks are copied as they are. ([#556])
- A translation that Føhn wrote is updated when its source changes, and never when a person edited it. `wp foehn-translate status` shows the number of posts that are untranslated, translated, outdated or edited for each language, and the outdated ids. ([#556])
- `wp foehn-translate run` translates the strings and the content within a time budget (`--time-limit`), one run at a time. A daily `#[AsCron]` job does the same for a few seconds when `TranslationConfig` has `cron: true`. ([#556])
- `TranslationConfig` has `postStatus` (default `draft`), `cron` (default `false`) and `cronTimeBudget` (default `20`). ([#556])
- New package `studiometa/foehn-translate`: the `Translator` contract with a `bergamot` and a `fake` driver, a translation memory in `WP_LANG_DIR/foehn-translate/`, and `TranslationConfig` (`app/translation.config.php`) with the source language and the locale of each language to translate into. ([#554])
- `wp foehn-translate strings` translates the strings of the theme (PHP and Twig) that no human translation covers, checks that the placeholders and the HTML tags are kept, and writes `WP_LANG_DIR/themes/<domain>-<locale>.l10n.php`. `--from-memory` calls no engine, for a deploy. ([#554])

[#552]: https://github.com/studiometa/foehn-framework/pull/552
[#553]: https://github.com/studiometa/foehn-framework/pull/553
[#554]: https://github.com/studiometa/foehn-framework/pull/554
[#556]: https://github.com/studiometa/foehn-framework/pull/556

## 0.15.1 - 2026-12-15

### Fixed

- `tests/php/bootstrap.php` of `foehn-base-dev` uses an early `continue`, so the `prefer-early-continue` rule of Mago no longer rewrites this managed file in a project ([#549])

[#549]: https://github.com/studiometa/foehn-framework/pull/549

## 0.15.0 - 2026-12-15

All the changes since 0.14.0, from the prereleases 0.15.0-beta.0 to 0.15.0-beta.6 below. Read the **Breaking** entries before you upgrade: `rector/upgrade.php` applies some of them.

### Added

- A `blockHooks` argument on `#[AsBlock]`. WordPress inserts the block before, after or inside each anchor block, in templates, template parts, patterns, navigation menus and post content: `blockHooks: ['core/post-content' => 'after']`. Føhn gives it to `register_block_type()` as `block_hooks`, and `BlockJsonGenerator` writes it as `blockHooks`. ([#492])
- `#[AsAdminColumn]` adds a column to the admin list of a post type. The column shows a meta value or the HTML of a method, and can sort the list by the meta value or through a method. A post with no value stays in the sorted list. ([#494])
- `#[AsAdminFilter]` adds a dropdown above the admin list of a post type. The selected value filters the list by a meta key or through a method. A value that is not one of the options filters nothing. ([#494])
- `#[AsBlockStyle]` registers a block style with `register_block_style()`, for core blocks and theme blocks: `#[AsBlockStyle(block: 'core/image', name: 'polaroid', label: 'Polaroid')]`. The attribute takes one block name or a list, and an optional `inlineStyle`, `styleHandle` or `styleData`. ([#493])
- `#[AsBlockVariation]` registers a block variation on the server, through the `get_block_type_variations` filter, so it needs no editor JavaScript: `#[AsBlockVariation(block: 'core/group', name: 'card', title: 'Card', attributes: ['className' => 'card'])]`. `isActive` takes attribute names. ([#493])
- `#[AsAbility(name, label, description, capability, public, category)]` registers a class as a WordPress ability with `wp_register_ability()`, on `wp_abilities_api_init`. AI agents (through the MCP adapter), the REST API and WP-CLI can then find the ability and run it. The class has a public `__invoke()` method with no parameter, or with one input DTO. Føhn makes the input JSON Schema from the typed constructor of the DTO (scalars, `?T`, backed enums, nested DTOs, `list<T>` and `array<string, T>` from the docblock, defaults and `@param` descriptions), and the output schema from the return type. It refuses `mixed`, a missing type, a union and `array` with no item type: the ability is not registered and `wp foehn inspect problems` names the property. `capability` (default `edit_posts`) is the permission check. `public: true` sets `meta.public`, and also `meta.show_in_rest` on WordPress 7.0. See the [Abilities guide](https://studiometa.github.io/foehn-framework/guide/abilities). ([#495])
- `wp foehn make:ability <name>` writes an ability class and its input DTO. When one of the two files exists, it writes neither unless `--force` is given. ([#495])
- `GET /wp-json/foehn-search/v1/suggestions` takes a `post_type` parameter: the suggestions are then only posts of this type. A post type without a search document gives a `400`. `SearchIndex::suggest()` takes the same post type as a fourth argument. See [Suggestions](https://studiometa.github.io/foehn-framework/guide/search#suggestions). ([#496])
- `SuggestionsEndpoint::url(string $postType)` gives the suggestions URL of one post type in the current language, or `null` when the post type has no search document. Code that must not require `studiometa/foehn-search` reads the same URL through the `foehn/search/suggestions_url` filter: `apply_filters('foehn/search/suggestions_url', null, 'product')`. ([#496])
- The text field of the place locator shows suggestions of places when `studiometa/foehn-search` indexes `place`. `PlacesView::suggestionsUrl()` gives their URL, and `Filters.twig` then names a `SearchSuggestions` component with the `input` and `list` refs and the `endpoint` option. The package ships no script: the theme registers the component, and a suggestion is a link to the place page. Without `foehn-search`, the field stays as before. See [Suggestions](https://studiometa.github.io/foehn-framework/guide/places#suggestions). ([#496])
- `#[AsAbility]` takes `readonly`, `destructive` and `idempotent` (default `null`: not set). Føhn writes each one that is set to `meta.annotations` of `wp_register_ability()`. AI agents read these hints, and the REST run route of the Abilities API uses them to choose its HTTP method: `GET` for a read-only ability, `DELETE` for a destructive and idempotent ability, `POST` for all others. `wp foehn make:ability` writes `readonly: true`, and the `demo/find-projects` ability of the demo is read-only. See the [`#[AsAbility]` reference](https://studiometa.github.io/foehn-framework/api/as-ability#annotations). ([#508])
- The `FOEHN_RECORD_ERRORS` and `FOEHN_TRACE_REQUESTS` environment variables turn error recording and request tracing on (`1`) or off (`0`) in any environment, with no deploy. The order is: the value of `ErrorsConfig` or `TraceConfig`, then the variable, then the environment. The defaults do not change: on in `local` and `development`, off in the other environments. See [ErrorsConfig](https://studiometa.github.io/foehn-framework/api/errors-config). ([#497])
- A request with a valid `X-Foehn-Smoke: <expiry>.<signature>` header is traced and records its errors in any environment, production included. The signature is an HMAC of the method, the path and the expiry, with a key derived from `AUTH_KEY` and `AUTH_SALT`, valid 60 seconds at most. The response sends the id of the request in `X-Foehn-Request-Id`. A wrong or expired signature gives a normal request. `SignedRequest::fromSalts()->header()` makes the header, and `wp foehn trace <path>` now signs its request, so it works on a production site. See [Signed requests](https://studiometa.github.io/foehn-framework/guide/request-trace#signed-requests). ([#497])
- A page about how to send the error log to a log store with Grafana Alloy, Vector or Fluent Bit. See [Collect the Error Log](https://studiometa.github.io/foehn-framework/guide/error-log-collection). ([#497])
- The runtime image creates `/var/log/foehn`, writable by PHP, and sets `FOEHN_ERROR_LOG_DIR=/var/log/foehn`. ([#497])
- `wp foehn smoke [--url=<base>] [--output=<path>] [--fail-on=<level>] [--dry-run]` requests the pages that Føhn finds, with a signed `X-Foehn-Smoke` header, and reads the PHP errors that each request recorded, shown on the page or not, in any environment. It requests the home page, the archive and the newest post of each public post type, one term of each public taxonomy, a URL of each template a controller claims, and each rewrite rule and GET REST route with no parameter. It skips a route with a parameter, with a message. It prints one line per URL and exits with `1` on a status of 500 or more, or on a recorded error at or above `--fail-on` (`warning` by default). `--output` writes a JSON report for CI. Use it after a deploy, or in CI after a dependency update, before an automerge. See [Diagnostic Commands](https://studiometa.github.io/foehn-framework/guide/cli-diagnostics#smoke). ([#498])
- `smoke-known-errors.json` at the root of a project lists the errors that `wp foehn smoke` reports without a failure, each with its fingerprint and a reason. The command reports each entry that matched no error. ([#498])
- `wp foehn deploy` runs the Føhn steps of a deploy in order: `salts:generate --yes`, `wp core update-db`, `migrate --force`, `discovery:clear`, `cache:clear`, `cache:warm --sync` (with `--warm`) and `verify --profile=<profile>` (`production` in production by default). It stops at the first step that fails, with its exit status, runs in production without `--force`, and `--dry-run` lists the steps. A deploy script can replace these commands with `wp foehn deploy`, inside its `wp core is-installed` check. ([#475])
- `composer foehn:scaffold --from-lock=<ref>` compares the `composer.lock` of the Git reference `<ref>` (default `HEAD`) with the current one, and applies the scaffold changes of each updated package, with its version in `<ref>` as the base of the `merge` files. Use it after `composer update --no-plugins`, for example in a Renovate `postUpgradeTasks`. Run `composer install` first: the command stops when `vendor/` does not match `composer.lock`. A conflict message now gives the command that writes the conflict markers. See [Scaffold](https://studiometa.github.io/foehn-framework/guide/scaffold#renovate). ([#502])
- New package `studiometa/foehn-scaffold`: a Composer plugin that keeps the project files that packages ship up to date. A package declares its files in `extra.foehn-scaffold.files` of its `composer.json`, each with a mode: `managed` (the package writes the file again on each run), `seed` (written once, when the file does not exist) or `merge` (a three-way merge with `git merge-file` on each package update). The plugin writes the files on `composer install` and `composer update`. A package that requires another package replaces its files. A project adds lines to a `managed` file with `config/scaffold/<path>.prepend` and `.append`, and opts a file out or changes its mode in `extra.foehn-scaffold.files` of its root `composer.json`. Only the packages named `studiometa/foehn-*` and the packages in `extra.foehn-scaffold.allowed-packages` of the root `composer.json` write files: the plugin skips the other packages, with a warning. A merge conflict stops the run, and no file is written. `composer foehn:scaffold` writes the files, `--check` exits with `1` when a file is not in the expected state, and `--conflicts` writes the conflict markers. See [Scaffold](https://studiometa.github.io/foehn-framework/guide/scaffold). ([#501])
- New package `studiometa/foehn-base`, the base layer of a project. It requires `studiometa/foehn`, `studiometa/foehn-installer` and `studiometa/foehn-scaffold` at its own exact version, `wp-cli/wp-cli-bundle` and `composer/installers`. With `studiometa/foehn-scaffold`, it writes the nginx rules of `/_image/` and of the browser error endpoint (`config/nginx/foehn-http.conf` and `config/nginx/foehn-server.conf`, `managed`), `config/wordpress.production.config.php` and `wp-cli.yml` (`merge`). Include the two nginx files in the configuration of the server. See [Scaffold](https://studiometa.github.io/foehn-framework/guide/scaffold#the-base-layers). ([#504])
- New package `studiometa/foehn-base-dev`, the development layer of a project, for `require-dev`. It requires Pest, Mago and `php-stubs/wordpress-stubs`, and writes `tests/php/Pest.php` and `tests/php/bootstrap.php` (`managed`), `tests/php/stubs.php` (`seed`), `phpunit.xml` and `mago.toml` (`merge`). ([#504])
- A package can declare migrations by version in `extra.foehn-scaffold.migrations`: a PHP script, or a Rector configuration with `{ "rector": "<path>" }`. On `composer update` and on `composer foehn:scaffold --from-lock=<ref>`, the scaffold runs each migration whose version is after the previous version of the package and not after the new one, lowest layer first and oldest version first. The versions come from `composer.lock`, so a migration runs once, and the project stores nothing. A migration does not run on a first install, on a downgrade, on a development version, with `--check`, or when the files have conflicts. See [Scaffold](https://studiometa.github.io/foehn-framework/guide/scaffold#migrations). ([#503])
- `studiometa/foehn-base-dev` writes `mago-foehn.toml` (`managed`), the conventions of Føhn for the code of a project, and the `composer lint` script of the starter runs it with `mago --config mago-foehn.toml guard`. The code in `theme/app` does not use `Studiometa\Foehn\Cache\Ttl` (`@internal`), `Tempest\Support\**` or `Tempest\Generation\**`. `Tempest\Container\`, `Tempest\Discovery\` and `Tempest\Reflection\` stay allowed. To run the rules in an existing project, add `mago --config mago-foehn.toml guard` to its `lint` script after `composer update`. See [Scaffold](https://studiometa.github.io/foehn-framework/guide/scaffold#the-conventions-of-foehn). ([#510])
- `TimberConfig(twigCache: …)` keeps the compiled Twig templates in `wp-content/cache/foehn/twig`, through the `timber/twig/environment/options` filter at priority 5. The value is `true`, `false` or `'production'` (default): `'production'` turns the cache on in the `production` environment only. A project that turned the cache on with its own filter can remove that filter. See [TimberConfig](https://studiometa.github.io/foehn-framework/api/timber-config#twig-cache). ([#520])
- `wp foehn verify --profile=production` has a `twig-cache` check. It fails when the Twig cache is on and Twig cannot write its directory. ([#520])
- `FoehnConfig::hooks` takes a configured instance of a hook class next to the class names, for example `new GenericLoginErrors(message: '...')`. The class name keeps the default options. An instance works with the production discovery cache, and a change to its options needs no `wp foehn discovery:clear`. ([#523])
- Options on the built-in hooks: `CleanHeadTags` (`tags`, with the `CleanHeadTags::EXTENDED` preset that also removes the generator tag, the feed links, the emoji script, the oEmbed discovery links and the resource hints), `GenericLoginErrors` (`message`), `CleanImageSizes` (`keep`), `DisableBlockStyles` (`handles`) and `YouTubeNoCookieHooks` (`onlyIframes`). An option of the wrong PHP type throws a `TypeError`, and an option with a wrong value (an empty message, an unknown tag) throws an `InvalidArgumentException`. ([#523])
- `#[AsPostType]`, `#[AsTaxonomy]`, `#[AsMenu]` and `#[AsAcfOptionsPage]` take an `order` argument (`int`, default `0`). These items register by `order`, lower first, then by class name. See [Registration order](https://studiometa.github.io/foehn-framework/guide/discovery#registration-order). ([#522])
- `TimberConfig(shareTwigEnvironment: true)` makes Timber build one Twig environment and reuse it for each render of the request, through the `timber/twig/environment/shared` filter of Timber 2.6. With Timber 2.5, the option has no effect. Each render after the first saves the cost of building an environment, about 0.5 ms. Timber then reads the `timber/twig*` and `timber/loader/twig` hooks only once, so register them before the first render, and add template paths with `timber/locations` or `timber/loader/loader`, not with `addPath()` in `timber/twig`. The default is `false`. See [TimberConfig](https://studiometa.github.io/foehn-framework/api/timber-config#shared-twig-environment). ([#529])
- `createFakeViewEngine()` records the templates of the last render in `$templates`, so a controller test can check the templates it asks for ([#530])
- `PageCacheConfig::$speculationEagerness` sets how early the browser prefetches a link while the page cache is on, `moderate` by default ([#531])
- A section request accepts `POST`, so a form can post to its own section and `Fetch` replaces the form with the result: `POST /contact/?foehn_sections=contact-form` runs the same controller and page template as `POST /contact/`. Before the controller runs, Føhn answers `403` to a `POST` from another origin (`Sec-Fetch-Site`, else `Origin` against the `Host` of the request), so the form needs no nonce and the page stays in the page cache ([#536])
- `AllowedBlocksConfig` (`app/allowed-blocks.config.php`) sets the blocks that the editor offers: one list for all posts (`blocks`), one for each post type (`postTypes`) and one for each page template (`templates`, the file without `.php`). The most specific list replaces the others. An entry is a block name or a pattern with `*`, such as `acf/*`. Føhn applies the lists with the `allowed_block_types_all` filter, so a project no longer writes this filter by hand ([#542])
- `foehn_pagination()` in Twig and the `Query\Paginator` service give a typed `Query\Pagination` for the main query, a `WP_Query` or a Timber `PostQuery`: the current page, the number of pages and of posts, the previous and next links, and the page links with ellipses. Its links keep the query string as it was written (`?genre=rock,jazz` stays a URL the page cache keys), and drop `foehn_sections` and the ignored query arguments of the page cache. The property names are the ones of Timber's pagination, but an ellipsis has no `link` (test `page.isEllipsis`), and `prev` and `next` are `null` when there is no such page ([#543])
- `PostQueryBuilder::paginate($perPage)` runs a query for one page, read from the request, and returns a Timber `PostQuery` that `foehn_pagination()` can paginate ([#543])
- `foehn_section_params('posts')` gives the `params` option of a `Fetch` link or form that asks for sections of its destination. Use it rather than `data-option-src="{{ foehn_section_url(…) }}"` on an element with `data-option-history`: `@studiometa/ui` 2 replays a `src` as it is on back and forward, so it loads the wrong page ([#543])
- The starter's pagination component uses `foehn_pagination()`, shows ellipses, and changes the page of the archive in place through the `posts` section ([#543])
- A WPML adapter for the `Multilingual` contract, `Studiometa\Foehn\Integrations\Wpml\Wpml`: when WPML is active and its setup is done, `multilingual()` gives it, and the language switcher (`languages()` in Twig and PHP), the purge of the translations of a post, the translatable settings, the search indexes and the place locator work with WPML as with Polylang, with no change in the templates ([#544])
- `Multilingual::queryLanguage()` gives the `lang` query argument for a language or for every language (`''` for Polylang, `all` for WPML), and `Multilingual::inLanguage()` runs a callback in a language ([#544])
- `studiometa/foehn-acf`: `#[AsAcfLayout]` makes a class a layout of ACF flexible content fields, with its fields, its template (`flexible/<name>` by default) and a `compose()` for the data of the template. An `#[AsAcfBlock]` class is a layout too, with no change: the same fields, `compose()` and template serve the block editor and the field ([#545])
- `studiometa/foehn-acf`: `AcfLayouts::of(QuoteLayout::class, HeroBlock::class)` gives the layouts of a flexible content field to acf-builder's `addLayouts()`. Each layout is named after the `name` of its attribute and labelled with its `title`, and the keys of its fields come from the layout name, so a renamed class keeps its content ([#545])
- `studiometa/foehn-acf`: the `flexible()` Twig function renders a flexible content field layout by layout: `{{ flexible(post, 'sections') }}` reads the field with the Timber transforms of block fields, and `{{ flexible(items) }}` renders rows already read, such as a flexible content field inside a layout ([#545])
- `studiometa/foehn-acf`: `AcfBlockRenderer::renderFields()` renders an ACF block with field values read elsewhere, and `AcfBlockFields::field()` reads one field of a post, a term, a user or an options page with the transforms of block fields ([#545])

### Changed

- **Breaking:** The entries of the error log use the OpenTelemetry field names: `class` is now `exception.type`, `message` is `exception.message`, `stack` is `exception.stacktrace` (one frame per line), and `requestId` is `http.request.id`. Each entry also has `fingerprint`, `service.name`, `service.version`, `deployment.environment.name` and `foehn.version`. `wp foehn errors` reads the entries of both versions. A script that reads `wp foehn errors --format=json` must use the new names. ([#497])
- **Breaking:** The error log moves outside the web root, from `wp-content/cache/foehn/errors/errors.jsonl` to `var/log/foehn/errors.jsonl` in the project, so the web server cannot serve it. The `FOEHN_ERROR_LOG_DIR` environment variable gives another directory. Add `/var/` to the `.gitignore` of the project, and make the directory writable by the PHP user. The browser error samples stay in `wp-content/cache/foehn/errors`. ([#497])
- **Breaking:** a class that implements `Studiometa\Foehn\Contracts\Multilingual` must also implement `queryLanguage()` and `inLanguage()` ([#544])
- The error recorder writes one error at most 10 times per minute, for all requests together, so a warning in a partial of each page does not fill the log. A signed request is not limited. ([#497])
- The page cache bypasses each request with the `X-Foehn-Smoke` header, in PHP and in the nginx and Apache rules. The rules change, so `wp foehn cache:status` reports the installed rules as old: run `wp foehn cache:config` again. ([#497])
- The smoke tests of the starter run `wp foehn smoke` in place of the request of the home page. Add a test to `tests/smoke/` only for a page that the command does not find. ([#498])
- The starter requires WP-CLI with Composer (`wp-cli/wp-cli-bundle` `^3`). A deploy script runs `vendor/bin/wp`, at the version of `composer.lock`, and does not download a WP-CLI phar. ([#475])
- The runtime image has no WP-CLI of its own: `wp` runs the WP-CLI of the project, `/app/vendor/bin/wp`, which the project requires with Composer (`wp-cli/wp-cli-bundle`). In a container with no `vendor/bin/wp`, `wp` says so and exits with status `127`, and the page cache rules and the cron job do nothing. ([#486])
- `wp foehn verify --profile=updates` does not count the diagnostics that WP-CLI raises itself when WP-CLI is a Composer dependency (`vendor/wp-cli/`), as it already did for the WP-CLI Phar. ([#486])
- The starter requires `studiometa/foehn-base` and `studiometa/foehn-base-dev` instead of `composer/installers`, Pest, Mago and `php-stubs/wordpress-stubs`, and allows the `studiometa/foehn-scaffold` plugin. A project made with `composer create-project` gets the files of the two layers from the plugin. To move an existing project to the layers, require `studiometa/foehn-base` and `studiometa/foehn-scaffold` at the version of `studiometa/foehn`, require `studiometa/foehn-base-dev` in `require-dev`, add `"studiometa/foehn-scaffold": true` to `config.allow-plugins`, and run `composer update`. The plugin replaces `tests/php/Pest.php` and `tests/php/bootstrap.php`: move your own Pest helpers to `config/scaffold/tests/php/Pest.php.append` first. Keep the exact pins of `studiometa/foehn`, `studiometa/foehn-installer` and `studiometa/foehn-scaffold` in the project: Composer reads the stability flag of a prerelease only in the root `composer.json`. See [Starter Theme](https://studiometa.github.io/foehn-framework/guide/starter-theme#layers). ([#504])
- A post of type `post` now gets the template name `single-post`, between `single-post-{slug}` and `single`, as in the WordPress hierarchy. A controller that claims `single-post` now renders posts, and `wp foehn inspect` gives it a test URL. A project with no `single-post` controller still renders `single`. A controller that claims `single-*` still gets posts first, through `single-post-{slug}`. The `SingleController` of the starter already renders a `pages/single-post` view when it exists, so its views do not change. ([#519])
- The Twig cache is on in production by default, so Timber does not compile each template on each request. A template edited on the server is not seen until `wp foehn cache:clear` runs. A deploy clears the cache: `composer install` removes `wp-content/cache/foehn/`, and `wp foehn deploy` runs `cache:clear`. To keep the previous behavior, return `new TimberConfig(twigCache: false)` from `app/timber.config.php`. ([#520])
- `wp foehn cache:clear` also deletes the compiled Twig templates, also when the Twig cache is off. `cache:clear --page=<url>` keeps them. ([#520])
- Each discovery registers its items in a fixed order: by location, then by class name in a location. Before, the items of a location registered in the order of the filesystem, which could be different on two servers or between a request with the discovery cache and a request without it. After the update, the order of the post types, taxonomies, menu locations, options pages and other items in the admin can change. To keep an order, set `order` on these attributes. ([#522])
- `StudiometaUi` adds the `@ui` and `@svg` namespaces on the `timber/loader/loader` filter, so they work with the shared Twig environment, and `Timber::compile('@ui/…')` finds the template. A project that overrides a component with `prependPath()` in `timber/twig` must move this call to `timber/loader/loader` at a later priority (see the docblock of `StudiometaUi`). ([#529])
- The base layer no longer defines `WP_SPECULATIVE_LOADING_DEFAULT_EAGERNESS` in `config/wordpress.production.config.php`: the page cache sets the eagerness itself, and a project can now change it in its page cache configuration ([#531])
- While the discovery cache is on, the discovery locations and the `*.config.php` files are kept in `wp-content/cache/foehn/bootstrap.php`: a request no longer reads `vendor/composer/installed.json` or walks the directories, which saves about 3.4 ms per request in the benchmark ([#539])
- The boot cache follows the `*.config.php` files of the project: a request checks the modification time of each directory of the project's discovery locations, so a config file that is added, renamed or deleted is found by the next request, with no `discovery:clear` ([#539])
- `wp foehn discovery:clear` and `wp foehn discovery:generate` also delete this boot cache ([#539])
- The Polylang guide is now the Multilingual guide (`/guide/multilingual`), for Polylang and WPML. `/guide/polylang` links to its sections ([#544])

### Removed

- **Breaking:** The `template` argument of `#[AsBlock]` and `#[AsAcfBlock]`. No code read it: `render()` gives the markup of a block. Remove the argument, and render the template in `render()`, for example `$this->view->render('blocks/hero', $context)`. `rector/upgrade.php` applies this change: it removes the argument. ([#491])

### Fixed

- Video embeds ignore a YouTube `t` parameter that is not a string, such as `?t[]=120`, and no longer throw a `TypeError`. ([#489])
- Search documents skip the terms of a taxonomy that WordPress returns as a `WP_Error`. ([#489])
- Place search no longer fails when `WP_Query::$posts` is `null`. ([#489])
- The starter menus seeder and archive controller check the values that they read from WordPress. ([#489])
- A block that `wp foehn make:block` or `wp foehn-acf make:acf-block` makes renders its template, `templates/blocks/<name>.twig`. Before, its `render()` returned an empty string, so the block showed nothing. The class injects `ViewEngineInterface` and renders the template with the data of `compose()`. ([#491])
- A class that a deploy adds is registered on the first request of the new release, also when the discovery cache of the earlier release stays on disk (a cache directory shared between releases, a custom `DiscoveryConfig::$cachePath` or a restored backup). The discovery cache stores a fingerprint of the code: the hash of `composer.lock`, `service.version` in `OTEL_RESOURCE_ATTRIBUTES`, and the version and Git commit of the project from `vendor/composer/installed.php`. When the fingerprint changes, the next request empties the cache and scans again. A deploy script does not need to delete the cache directory. To make each release change the fingerprint, set `OTEL_RESOURCE_ATTRIBUTES=service.version=<release>`, with the same value for PHP-FPM and WP-CLI. `wp foehn discovery:status` shows the fingerprint and the fingerprint the cache was written for. See [Discovery Cache](https://studiometa.github.io/foehn-framework/guide/discovery-cache#fingerprint). ([#521])
- The must-use plugin loader loads nothing before WordPress is installed, so a plugin that creates its own tables, such as Action Scheduler, no longer stops `wp core install` ([#532])
- The page cache keys a percent-encoded value decoded, so `?foehn_sections=list%2Ccount` and `?genre=rock%2Cjazz` use the file of `?foehn_sections=list,count` and `?genre=rock,jazz` instead of bypassing the cache. The `Fetch` component of `@studiometa/ui` sends this encoded form for its `params`. The drop-in serves the encoded form, and nginx serves the comma form only. A `+`, a double encoding, an encoded name and a member of `name[]` that decodes to a comma are still a bypass ([#546])

### Dependencies

- Update dependency carthage-software/mago to ~1.65.0. ([#518])
- Update the devDependencies of the monorepo, the starter, the demo and the Vite plugin: oxfmt 0.82.0, oxlint 1.97.0, lint-staged 17.7.0 and @fontsource-variable/inter 5.3.1. ([#518])
- Update dependency vite to v8.4.2 ([#527])

[#475]: https://github.com/studiometa/foehn-framework/pull/475
[#486]: https://github.com/studiometa/foehn-framework/pull/486
[#489]: https://github.com/studiometa/foehn-framework/pull/489
[#491]: https://github.com/studiometa/foehn-framework/pull/491
[#492]: https://github.com/studiometa/foehn-framework/pull/492
[#493]: https://github.com/studiometa/foehn-framework/pull/493
[#494]: https://github.com/studiometa/foehn-framework/pull/494
[#495]: https://github.com/studiometa/foehn-framework/pull/495
[#496]: https://github.com/studiometa/foehn-framework/pull/496
[#497]: https://github.com/studiometa/foehn-framework/pull/497
[#498]: https://github.com/studiometa/foehn-framework/pull/498
[#501]: https://github.com/studiometa/foehn-framework/pull/501
[#502]: https://github.com/studiometa/foehn-framework/pull/502
[#503]: https://github.com/studiometa/foehn-framework/pull/503
[#504]: https://github.com/studiometa/foehn-framework/pull/504
[#508]: https://github.com/studiometa/foehn-framework/pull/508
[#510]: https://github.com/studiometa/foehn-framework/pull/510
[#518]: https://github.com/studiometa/foehn-framework/pull/518
[#519]: https://github.com/studiometa/foehn-framework/pull/519
[#520]: https://github.com/studiometa/foehn-framework/pull/520
[#521]: https://github.com/studiometa/foehn-framework/pull/521
[#522]: https://github.com/studiometa/foehn-framework/pull/522
[#523]: https://github.com/studiometa/foehn-framework/pull/523
[#527]: https://github.com/studiometa/foehn-framework/pull/527
[#529]: https://github.com/studiometa/foehn-framework/pull/529
[#530]: https://github.com/studiometa/foehn-framework/pull/530
[#531]: https://github.com/studiometa/foehn-framework/pull/531
[#532]: https://github.com/studiometa/foehn-framework/pull/532
[#536]: https://github.com/studiometa/foehn-framework/pull/536
[#539]: https://github.com/studiometa/foehn-framework/pull/539
[#542]: https://github.com/studiometa/foehn-framework/pull/542
[#543]: https://github.com/studiometa/foehn-framework/pull/543
[#544]: https://github.com/studiometa/foehn-framework/pull/544
[#545]: https://github.com/studiometa/foehn-framework/pull/545
[#546]: https://github.com/studiometa/foehn-framework/pull/546

## 0.15.0-beta.6 - 2026-12-15

### Added

- A section request accepts `POST`, so a form can post to its own section and `Fetch` replaces the form with the result: `POST /contact/?foehn_sections=contact-form` runs the same controller and page template as `POST /contact/`. Before the controller runs, Føhn answers `403` to a `POST` from another origin (`Sec-Fetch-Site`, else `Origin` against the `Host` of the request), so the form needs no nonce and the page stays in the page cache ([#536])
- `AllowedBlocksConfig` (`app/allowed-blocks.config.php`) sets the blocks that the editor offers: one list for all posts (`blocks`), one for each post type (`postTypes`) and one for each page template (`templates`, the file without `.php`). The most specific list replaces the others. An entry is a block name or a pattern with `*`, such as `acf/*`. Føhn applies the lists with the `allowed_block_types_all` filter, so a project no longer writes this filter by hand ([#542])
- `foehn_pagination()` in Twig and the `Query\Paginator` service give a typed `Query\Pagination` for the main query, a `WP_Query` or a Timber `PostQuery`: the current page, the number of pages and of posts, the previous and next links, and the page links with ellipses. Its links keep the query string as it was written (`?genre=rock,jazz` stays a URL the page cache keys), and drop `foehn_sections` and the ignored query arguments of the page cache. The property names are the ones of Timber's pagination, but an ellipsis has no `link` (test `page.isEllipsis`), and `prev` and `next` are `null` when there is no such page ([#543])
- `PostQueryBuilder::paginate($perPage)` runs a query for one page, read from the request, and returns a Timber `PostQuery` that `foehn_pagination()` can paginate ([#543])
- `foehn_section_params('posts')` gives the `params` option of a `Fetch` link or form that asks for sections of its destination. Use it rather than `data-option-src="{{ foehn_section_url(…) }}"` on an element with `data-option-history`: `@studiometa/ui` 2 replays a `src` as it is on back and forward, so it loads the wrong page ([#543])
- The starter's pagination component uses `foehn_pagination()`, shows ellipses, and changes the page of the archive in place through the `posts` section ([#543])
- A WPML adapter for the `Multilingual` contract, `Studiometa\Foehn\Integrations\Wpml\Wpml`: when WPML is active and its setup is done, `multilingual()` gives it, and the language switcher (`languages()` in Twig and PHP), the purge of the translations of a post, the translatable settings, the search indexes and the place locator work with WPML as with Polylang, with no change in the templates ([#544])
- `Multilingual::queryLanguage()` gives the `lang` query argument for a language or for every language (`''` for Polylang, `all` for WPML), and `Multilingual::inLanguage()` runs a callback in a language ([#544])
- `studiometa/foehn-acf`: `#[AsAcfLayout]` makes a class a layout of ACF flexible content fields, with its fields, its template (`flexible/<name>` by default) and a `compose()` for the data of the template. An `#[AsAcfBlock]` class is a layout too, with no change: the same fields, `compose()` and template serve the block editor and the field ([#545])
- `studiometa/foehn-acf`: `AcfLayouts::of(QuoteLayout::class, HeroBlock::class)` gives the layouts of a flexible content field to acf-builder's `addLayouts()`. Each layout is named after the `name` of its attribute and labelled with its `title`, and the keys of its fields come from the layout name, so a renamed class keeps its content ([#545])
- `studiometa/foehn-acf`: the `flexible()` Twig function renders a flexible content field layout by layout: `{{ flexible(post, 'sections') }}` reads the field with the Timber transforms of block fields, and `{{ flexible(items) }}` renders rows already read, such as a flexible content field inside a layout ([#545])
- `studiometa/foehn-acf`: `AcfBlockRenderer::renderFields()` renders an ACF block with field values read elsewhere, and `AcfBlockFields::field()` reads one field of a post, a term, a user or an options page with the transforms of block fields ([#545])

### Changed

- While the discovery cache is on, the discovery locations and the `*.config.php` files are kept in `wp-content/cache/foehn/bootstrap.php`: a request no longer reads `vendor/composer/installed.json` or walks the directories, which saves about 3.4 ms per request in the benchmark ([#539])
- The boot cache follows the `*.config.php` files of the project: a request checks the modification time of each directory of the project's discovery locations, so a config file that is added, renamed or deleted is found by the next request, with no `discovery:clear` ([#539])
- `wp foehn discovery:clear` and `wp foehn discovery:generate` also delete this boot cache ([#539])
- **Breaking:** a class that implements `Studiometa\Foehn\Contracts\Multilingual` must also implement `queryLanguage()` and `inLanguage()` ([#544])
- The Polylang guide is now the Multilingual guide (`/guide/multilingual`), for Polylang and WPML. `/guide/polylang` links to its sections ([#544])

### Fixed

- The page cache keys a percent-encoded value decoded, so `?foehn_sections=list%2Ccount` and `?genre=rock%2Cjazz` use the file of `?foehn_sections=list,count` and `?genre=rock,jazz` instead of bypassing the cache. The `Fetch` component of `@studiometa/ui` sends this encoded form for its `params`. The drop-in serves the encoded form, and nginx serves the comma form only. A `+`, a double encoding, an encoded name and a member of `name[]` that decodes to a comma are still a bypass ([#546])

[#536]: https://github.com/studiometa/foehn-framework/pull/536
[#539]: https://github.com/studiometa/foehn-framework/pull/539
[#542]: https://github.com/studiometa/foehn-framework/pull/542
[#543]: https://github.com/studiometa/foehn-framework/pull/543
[#544]: https://github.com/studiometa/foehn-framework/pull/544
[#545]: https://github.com/studiometa/foehn-framework/pull/545
[#546]: https://github.com/studiometa/foehn-framework/pull/546

## 0.15.0-beta.5 - 2026-12-14

### Added

- `createFakeViewEngine()` records the templates of the last render in `$templates`, so a controller test can check the templates it asks for ([#530])
- `PageCacheConfig::$speculationEagerness` sets how early the browser prefetches a link while the page cache is on, `moderate` by default ([#531])

### Changed

- The base layer no longer defines `WP_SPECULATIVE_LOADING_DEFAULT_EAGERNESS` in `config/wordpress.production.config.php`: the page cache sets the eagerness itself, and a project can now change it in its page cache configuration ([#531])

### Fixed

- The must-use plugin loader loads nothing before WordPress is installed, so a plugin that creates its own tables, such as Action Scheduler, no longer stops `wp core install` ([#532])

[#530]: https://github.com/studiometa/foehn-framework/pull/530
[#531]: https://github.com/studiometa/foehn-framework/pull/531
[#532]: https://github.com/studiometa/foehn-framework/pull/532

## 0.15.0-beta.4 - 2026-12-14

### Added

- `TimberConfig(shareTwigEnvironment: true)` makes Timber build one Twig environment and reuse it for each render of the request, through the `timber/twig/environment/shared` filter of Timber 2.6. With Timber 2.5, the option has no effect. Each render after the first saves the cost of building an environment, about 0.5 ms. Timber then reads the `timber/twig*` and `timber/loader/twig` hooks only once, so register them before the first render, and add template paths with `timber/locations` or `timber/loader/loader`, not with `addPath()` in `timber/twig`. The default is `false`. See [TimberConfig](https://studiometa.github.io/foehn-framework/api/timber-config#shared-twig-environment). ([#529])

### Changed

- `StudiometaUi` adds the `@ui` and `@svg` namespaces on the `timber/loader/loader` filter, so they work with the shared Twig environment, and `Timber::compile('@ui/…')` finds the template. A project that overrides a component with `prependPath()` in `timber/twig` must move this call to `timber/loader/loader` at a later priority (see the docblock of `StudiometaUi`). ([#529])

[#529]: https://github.com/studiometa/foehn-framework/pull/529

## 0.15.0-beta.3 - 2026-12-14

### Dependencies

- Update dependency vite to v8.4.2 ([#527])

[#527]: https://github.com/studiometa/foehn-framework/pull/527

## 0.15.0-beta.2 - 2026-12-10

### Added

- `TimberConfig(twigCache: …)` keeps the compiled Twig templates in `wp-content/cache/foehn/twig`, through the `timber/twig/environment/options` filter at priority 5. The value is `true`, `false` or `'production'` (default): `'production'` turns the cache on in the `production` environment only. A project that turned the cache on with its own filter can remove that filter. See [TimberConfig](https://studiometa.github.io/foehn-framework/api/timber-config#twig-cache). ([#520])
- `wp foehn verify --profile=production` has a `twig-cache` check. It fails when the Twig cache is on and Twig cannot write its directory. ([#520])
- `FoehnConfig::hooks` takes a configured instance of a hook class next to the class names, for example `new GenericLoginErrors(message: '...')`. The class name keeps the default options. An instance works with the production discovery cache, and a change to its options needs no `wp foehn discovery:clear`. ([#523])
- Options on the built-in hooks: `CleanHeadTags` (`tags`, with the `CleanHeadTags::EXTENDED` preset that also removes the generator tag, the feed links, the emoji script, the oEmbed discovery links and the resource hints), `GenericLoginErrors` (`message`), `CleanImageSizes` (`keep`), `DisableBlockStyles` (`handles`) and `YouTubeNoCookieHooks` (`onlyIframes`). An option of the wrong PHP type throws a `TypeError`, and an option with a wrong value (an empty message, an unknown tag) throws an `InvalidArgumentException`. ([#523])
- `#[AsPostType]`, `#[AsTaxonomy]`, `#[AsMenu]` and `#[AsAcfOptionsPage]` take an `order` argument (`int`, default `0`). These items register by `order`, lower first, then by class name. See [Registration order](https://studiometa.github.io/foehn-framework/guide/discovery#registration-order). ([#522])

### Changed

- A post of type `post` now gets the template name `single-post`, between `single-post-{slug}` and `single`, as in the WordPress hierarchy. A controller that claims `single-post` now renders posts, and `wp foehn inspect` gives it a test URL. A project with no `single-post` controller still renders `single`. A controller that claims `single-*` still gets posts first, through `single-post-{slug}`. The `SingleController` of the starter already renders a `pages/single-post` view when it exists, so its views do not change. ([#519])
- The Twig cache is on in production by default, so Timber does not compile each template on each request. A template edited on the server is not seen until `wp foehn cache:clear` runs. A deploy clears the cache: `composer install` removes `wp-content/cache/foehn/`, and `wp foehn deploy` runs `cache:clear`. To keep the previous behavior, return `new TimberConfig(twigCache: false)` from `app/timber.config.php`. ([#520])
- `wp foehn cache:clear` also deletes the compiled Twig templates, also when the Twig cache is off. `cache:clear --page=<url>` keeps them. ([#520])
- Each discovery registers its items in a fixed order: by location, then by class name in a location. Before, the items of a location registered in the order of the filesystem, which could be different on two servers or between a request with the discovery cache and a request without it. After the update, the order of the post types, taxonomies, menu locations, options pages and other items in the admin can change. To keep an order, set `order` on these attributes. ([#522])

### Fixed

- A class that a deploy adds is registered on the first request of the new release, also when the discovery cache of the earlier release stays on disk (a cache directory shared between releases, a custom `DiscoveryConfig::$cachePath` or a restored backup). The discovery cache stores a fingerprint of the code: the hash of `composer.lock`, `service.version` in `OTEL_RESOURCE_ATTRIBUTES`, and the version and Git commit of the project from `vendor/composer/installed.php`. When the fingerprint changes, the next request empties the cache and scans again. A deploy script does not need to delete the cache directory. To make each release change the fingerprint, set `OTEL_RESOURCE_ATTRIBUTES=service.version=<release>`, with the same value for PHP-FPM and WP-CLI. `wp foehn discovery:status` shows the fingerprint and the fingerprint the cache was written for. See [Discovery Cache](https://studiometa.github.io/foehn-framework/guide/discovery-cache#fingerprint). ([#521])

### Dependencies

- Update dependency carthage-software/mago to ~1.65.0. ([#518])
- Update the devDependencies of the monorepo, the starter, the demo and the Vite plugin: oxfmt 0.82.0, oxlint 1.97.0, lint-staged 17.7.0 and @fontsource-variable/inter 5.3.1. ([#518])

[#518]: https://github.com/studiometa/foehn-framework/pull/518
[#519]: https://github.com/studiometa/foehn-framework/pull/519
[#520]: https://github.com/studiometa/foehn-framework/pull/520
[#521]: https://github.com/studiometa/foehn-framework/pull/521
[#522]: https://github.com/studiometa/foehn-framework/pull/522
[#523]: https://github.com/studiometa/foehn-framework/pull/523

## 0.15.0-beta.1 - 2026-12-10

### Added

- `composer foehn:scaffold --from-lock=<ref>` compares the `composer.lock` of the Git reference `<ref>` (default `HEAD`) with the current one, and applies the scaffold changes of each updated package, with its version in `<ref>` as the base of the `merge` files. Use it after `composer update --no-plugins`, for example in a Renovate `postUpgradeTasks`. Run `composer install` first: the command stops when `vendor/` does not match `composer.lock`. A conflict message now gives the command that writes the conflict markers. See [Scaffold](https://studiometa.github.io/foehn-framework/guide/scaffold#renovate). ([#502])
- New package `studiometa/foehn-scaffold`: a Composer plugin that keeps the project files that packages ship up to date. A package declares its files in `extra.foehn-scaffold.files` of its `composer.json`, each with a mode: `managed` (the package writes the file again on each run), `seed` (written once, when the file does not exist) or `merge` (a three-way merge with `git merge-file` on each package update). The plugin writes the files on `composer install` and `composer update`. A package that requires another package replaces its files. A project adds lines to a `managed` file with `config/scaffold/<path>.prepend` and `.append`, and opts a file out or changes its mode in `extra.foehn-scaffold.files` of its root `composer.json`. Only the packages named `studiometa/foehn-*` and the packages in `extra.foehn-scaffold.allowed-packages` of the root `composer.json` write files: the plugin skips the other packages, with a warning. A merge conflict stops the run, and no file is written. `composer foehn:scaffold` writes the files, `--check` exits with `1` when a file is not in the expected state, and `--conflicts` writes the conflict markers. See [Scaffold](https://studiometa.github.io/foehn-framework/guide/scaffold). ([#501])
- New package `studiometa/foehn-base`, the base layer of a project. It requires `studiometa/foehn`, `studiometa/foehn-installer` and `studiometa/foehn-scaffold` at its own exact version, `wp-cli/wp-cli-bundle` and `composer/installers`. With `studiometa/foehn-scaffold`, it writes the nginx rules of `/_image/` and of the browser error endpoint (`config/nginx/foehn-http.conf` and `config/nginx/foehn-server.conf`, `managed`), `config/wordpress.production.config.php` and `wp-cli.yml` (`merge`). Include the two nginx files in the configuration of the server. See [Scaffold](https://studiometa.github.io/foehn-framework/guide/scaffold#the-base-layers). ([#504])
- New package `studiometa/foehn-base-dev`, the development layer of a project, for `require-dev`. It requires Pest, Mago and `php-stubs/wordpress-stubs`, and writes `tests/php/Pest.php` and `tests/php/bootstrap.php` (`managed`), `tests/php/stubs.php` (`seed`), `phpunit.xml` and `mago.toml` (`merge`). ([#504])
- A package can declare migrations by version in `extra.foehn-scaffold.migrations`: a PHP script, or a Rector configuration with `{ "rector": "<path>" }`. On `composer update` and on `composer foehn:scaffold --from-lock=<ref>`, the scaffold runs each migration whose version is after the previous version of the package and not after the new one, lowest layer first and oldest version first. The versions come from `composer.lock`, so a migration runs once, and the project stores nothing. A migration does not run on a first install, on a downgrade, on a development version, with `--check`, or when the files have conflicts. See [Scaffold](https://studiometa.github.io/foehn-framework/guide/scaffold#migrations). ([#503])
- `studiometa/foehn-base-dev` writes `mago-foehn.toml` (`managed`), the conventions of Føhn for the code of a project, and the `composer lint` script of the starter runs it with `mago --config mago-foehn.toml guard`. The code in `theme/app` does not use `Studiometa\Foehn\Cache\Ttl` (`@internal`), `Tempest\Support\**` or `Tempest\Generation\**`. `Tempest\Container\`, `Tempest\Discovery\` and `Tempest\Reflection\` stay allowed. To run the rules in an existing project, add `mago --config mago-foehn.toml guard` to its `lint` script after `composer update`. See [Scaffold](https://studiometa.github.io/foehn-framework/guide/scaffold#the-conventions-of-foehn). ([#510])

### Changed

- The starter requires `studiometa/foehn-base` and `studiometa/foehn-base-dev` instead of `composer/installers`, Pest, Mago and `php-stubs/wordpress-stubs`, and allows the `studiometa/foehn-scaffold` plugin. A project made with `composer create-project` gets the files of the two layers from the plugin. To move an existing project to the layers, require `studiometa/foehn-base` and `studiometa/foehn-scaffold` at the version of `studiometa/foehn`, require `studiometa/foehn-base-dev` in `require-dev`, add `"studiometa/foehn-scaffold": true` to `config.allow-plugins`, and run `composer update`. The plugin replaces `tests/php/Pest.php` and `tests/php/bootstrap.php`: move your own Pest helpers to `config/scaffold/tests/php/Pest.php.append` first. Keep the exact pins of `studiometa/foehn`, `studiometa/foehn-installer` and `studiometa/foehn-scaffold` in the project: Composer reads the stability flag of a prerelease only in the root `composer.json`. See [Starter Theme](https://studiometa.github.io/foehn-framework/guide/starter-theme#layers). ([#504])

[#501]: https://github.com/studiometa/foehn-framework/pull/501
[#502]: https://github.com/studiometa/foehn-framework/pull/502
[#503]: https://github.com/studiometa/foehn-framework/pull/503
[#504]: https://github.com/studiometa/foehn-framework/pull/504
[#510]: https://github.com/studiometa/foehn-framework/pull/510

## 0.15.0-beta.0 - 2026-12-10

### Added

- A `blockHooks` argument on `#[AsBlock]`. WordPress inserts the block before, after or inside each anchor block, in templates, template parts, patterns, navigation menus and post content: `blockHooks: ['core/post-content' => 'after']`. Føhn gives it to `register_block_type()` as `block_hooks`, and `BlockJsonGenerator` writes it as `blockHooks`. ([#492])
- `#[AsAdminColumn]` adds a column to the admin list of a post type. The column shows a meta value or the HTML of a method, and can sort the list by the meta value or through a method. A post with no value stays in the sorted list. ([#494])
- `#[AsAdminFilter]` adds a dropdown above the admin list of a post type. The selected value filters the list by a meta key or through a method. A value that is not one of the options filters nothing. ([#494])
- `#[AsBlockStyle]` registers a block style with `register_block_style()`, for core blocks and theme blocks: `#[AsBlockStyle(block: 'core/image', name: 'polaroid', label: 'Polaroid')]`. The attribute takes one block name or a list, and an optional `inlineStyle`, `styleHandle` or `styleData`. ([#493])
- `#[AsBlockVariation]` registers a block variation on the server, through the `get_block_type_variations` filter, so it needs no editor JavaScript: `#[AsBlockVariation(block: 'core/group', name: 'card', title: 'Card', attributes: ['className' => 'card'])]`. `isActive` takes attribute names. ([#493])
- `#[AsAbility(name, label, description, capability, public, category)]` registers a class as a WordPress ability with `wp_register_ability()`, on `wp_abilities_api_init`. AI agents (through the MCP adapter), the REST API and WP-CLI can then find the ability and run it. The class has a public `__invoke()` method with no parameter, or with one input DTO. Føhn makes the input JSON Schema from the typed constructor of the DTO (scalars, `?T`, backed enums, nested DTOs, `list<T>` and `array<string, T>` from the docblock, defaults and `@param` descriptions), and the output schema from the return type. It refuses `mixed`, a missing type, a union and `array` with no item type: the ability is not registered and `wp foehn inspect problems` names the property. `capability` (default `edit_posts`) is the permission check. `public: true` sets `meta.public`, and also `meta.show_in_rest` on WordPress 7.0. See the [Abilities guide](https://studiometa.github.io/foehn-framework/guide/abilities). ([#495])
- `wp foehn make:ability <name>` writes an ability class and its input DTO. When one of the two files exists, it writes neither unless `--force` is given. ([#495])
- `GET /wp-json/foehn-search/v1/suggestions` takes a `post_type` parameter: the suggestions are then only posts of this type. A post type without a search document gives a `400`. `SearchIndex::suggest()` takes the same post type as a fourth argument. See [Suggestions](https://studiometa.github.io/foehn-framework/guide/search#suggestions). ([#496])
- `SuggestionsEndpoint::url(string $postType)` gives the suggestions URL of one post type in the current language, or `null` when the post type has no search document. Code that must not require `studiometa/foehn-search` reads the same URL through the `foehn/search/suggestions_url` filter: `apply_filters('foehn/search/suggestions_url', null, 'product')`. ([#496])
- The text field of the place locator shows suggestions of places when `studiometa/foehn-search` indexes `place`. `PlacesView::suggestionsUrl()` gives their URL, and `Filters.twig` then names a `SearchSuggestions` component with the `input` and `list` refs and the `endpoint` option. The package ships no script: the theme registers the component, and a suggestion is a link to the place page. Without `foehn-search`, the field stays as before. See [Suggestions](https://studiometa.github.io/foehn-framework/guide/places#suggestions). ([#496])
- `#[AsAbility]` takes `readonly`, `destructive` and `idempotent` (default `null`: not set). Føhn writes each one that is set to `meta.annotations` of `wp_register_ability()`. AI agents read these hints, and the REST run route of the Abilities API uses them to choose its HTTP method: `GET` for a read-only ability, `DELETE` for a destructive and idempotent ability, `POST` for all others. `wp foehn make:ability` writes `readonly: true`, and the `demo/find-projects` ability of the demo is read-only. See the [`#[AsAbility]` reference](https://studiometa.github.io/foehn-framework/api/as-ability#annotations). ([#508])
- The `FOEHN_RECORD_ERRORS` and `FOEHN_TRACE_REQUESTS` environment variables turn error recording and request tracing on (`1`) or off (`0`) in any environment, with no deploy. The order is: the value of `ErrorsConfig` or `TraceConfig`, then the variable, then the environment. The defaults do not change: on in `local` and `development`, off in the other environments. See [ErrorsConfig](https://studiometa.github.io/foehn-framework/api/errors-config). ([#497])
- A request with a valid `X-Foehn-Smoke: <expiry>.<signature>` header is traced and records its errors in any environment, production included. The signature is an HMAC of the method, the path and the expiry, with a key derived from `AUTH_KEY` and `AUTH_SALT`, valid 60 seconds at most. The response sends the id of the request in `X-Foehn-Request-Id`. A wrong or expired signature gives a normal request. `SignedRequest::fromSalts()->header()` makes the header, and `wp foehn trace <path>` now signs its request, so it works on a production site. See [Signed requests](https://studiometa.github.io/foehn-framework/guide/request-trace#signed-requests). ([#497])
- A page about how to send the error log to a log store with Grafana Alloy, Vector or Fluent Bit. See [Collect the Error Log](https://studiometa.github.io/foehn-framework/guide/error-log-collection). ([#497])
- The runtime image creates `/var/log/foehn`, writable by PHP, and sets `FOEHN_ERROR_LOG_DIR=/var/log/foehn`. ([#497])
- `wp foehn smoke [--url=<base>] [--output=<path>] [--fail-on=<level>] [--dry-run]` requests the pages that Føhn finds, with a signed `X-Foehn-Smoke` header, and reads the PHP errors that each request recorded, shown on the page or not, in any environment. It requests the home page, the archive and the newest post of each public post type, one term of each public taxonomy, a URL of each template a controller claims, and each rewrite rule and GET REST route with no parameter. It skips a route with a parameter, with a message. It prints one line per URL and exits with `1` on a status of 500 or more, or on a recorded error at or above `--fail-on` (`warning` by default). `--output` writes a JSON report for CI. Use it after a deploy, or in CI after a dependency update, before an automerge. See [Diagnostic Commands](https://studiometa.github.io/foehn-framework/guide/cli-diagnostics#smoke). ([#498])
- `smoke-known-errors.json` at the root of a project lists the errors that `wp foehn smoke` reports without a failure, each with its fingerprint and a reason. The command reports each entry that matched no error. ([#498])
- `wp foehn deploy` runs the Føhn steps of a deploy in order: `salts:generate --yes`, `wp core update-db`, `migrate --force`, `discovery:clear`, `cache:clear`, `cache:warm --sync` (with `--warm`) and `verify --profile=<profile>` (`production` in production by default). It stops at the first step that fails, with its exit status, runs in production without `--force`, and `--dry-run` lists the steps. A deploy script can replace these commands with `wp foehn deploy`, inside its `wp core is-installed` check. ([#475])

### Changed

- **Breaking:** The entries of the error log use the OpenTelemetry field names: `class` is now `exception.type`, `message` is `exception.message`, `stack` is `exception.stacktrace` (one frame per line), and `requestId` is `http.request.id`. Each entry also has `fingerprint`, `service.name`, `service.version`, `deployment.environment.name` and `foehn.version`. `wp foehn errors` reads the entries of both versions. A script that reads `wp foehn errors --format=json` must use the new names. ([#497])
- **Breaking:** The error log moves outside the web root, from `wp-content/cache/foehn/errors/errors.jsonl` to `var/log/foehn/errors.jsonl` in the project, so the web server cannot serve it. The `FOEHN_ERROR_LOG_DIR` environment variable gives another directory. Add `/var/` to the `.gitignore` of the project, and make the directory writable by the PHP user. The browser error samples stay in `wp-content/cache/foehn/errors`. ([#497])
- The error recorder writes one error at most 10 times per minute, for all requests together, so a warning in a partial of each page does not fill the log. A signed request is not limited. ([#497])
- The page cache bypasses each request with the `X-Foehn-Smoke` header, in PHP and in the nginx and Apache rules. The rules change, so `wp foehn cache:status` reports the installed rules as old: run `wp foehn cache:config` again. ([#497])
- The smoke tests of the starter run `wp foehn smoke` in place of the request of the home page. Add a test to `tests/smoke/` only for a page that the command does not find. ([#498])
- The starter requires WP-CLI with Composer (`wp-cli/wp-cli-bundle` `^3`). A deploy script runs `vendor/bin/wp`, at the version of `composer.lock`, and does not download a WP-CLI phar. ([#475])
- The runtime image has no WP-CLI of its own: `wp` runs the WP-CLI of the project, `/app/vendor/bin/wp`, which the project requires with Composer (`wp-cli/wp-cli-bundle`). In a container with no `vendor/bin/wp`, `wp` says so and exits with status `127`, and the page cache rules and the cron job do nothing. ([#486])
- `wp foehn verify --profile=updates` does not count the diagnostics that WP-CLI raises itself when WP-CLI is a Composer dependency (`vendor/wp-cli/`), as it already did for the WP-CLI Phar. ([#486])

### Removed

- **Breaking:** The `template` argument of `#[AsBlock]` and `#[AsAcfBlock]`. No code read it: `render()` gives the markup of a block. Remove the argument, and render the template in `render()`, for example `$this->view->render('blocks/hero', $context)`. `rector/upgrade.php` applies this change: it removes the argument. ([#491])

### Fixed

- Video embeds ignore a YouTube `t` parameter that is not a string, such as `?t[]=120`, and no longer throw a `TypeError`. ([#489])
- Search documents skip the terms of a taxonomy that WordPress returns as a `WP_Error`. ([#489])
- Place search no longer fails when `WP_Query::$posts` is `null`. ([#489])
- The starter menus seeder and archive controller check the values that they read from WordPress. ([#489])
- A block that `wp foehn make:block` or `wp foehn-acf make:acf-block` makes renders its template, `templates/blocks/<name>.twig`. Before, its `render()` returned an empty string, so the block showed nothing. The class injects `ViewEngineInterface` and renders the template with the data of `compose()`. ([#491])

[#475]: https://github.com/studiometa/foehn-framework/pull/475
[#486]: https://github.com/studiometa/foehn-framework/pull/486
[#489]: https://github.com/studiometa/foehn-framework/pull/489
[#491]: https://github.com/studiometa/foehn-framework/pull/491
[#492]: https://github.com/studiometa/foehn-framework/pull/492
[#493]: https://github.com/studiometa/foehn-framework/pull/493
[#494]: https://github.com/studiometa/foehn-framework/pull/494
[#495]: https://github.com/studiometa/foehn-framework/pull/495
[#496]: https://github.com/studiometa/foehn-framework/pull/496
[#497]: https://github.com/studiometa/foehn-framework/pull/497
[#498]: https://github.com/studiometa/foehn-framework/pull/498
[#508]: https://github.com/studiometa/foehn-framework/pull/508

## 0.14.0 - 2026-12-08

### Added

- Føhn can purge the nginx proxy cache in front of the uploads bucket. Give the directory of the zone in `app/proxy-cache.production.config.php` with `new ProxyCacheConfig(directory: '/var/cache/nginx/uploads')`. Then `GlideTransformer::forget()` deletes the nginx cache files of the transforms after it deletes them in the bucket, and a deleted media leaves the nginx cache at the end of the request. Without this, nginx served the old objects for up to 30 days. The starter and the demo set it in production. ([#443])
- The page cache guide explains speculative loading: with the page cache on, define `WP_SPECULATIVE_LOADING_DEFAULT_EAGERNESS` as `moderate` in `config/wordpress.production.config.php`, so the browser prefetches a link when the pointer stays on it. The starter and the demo now do this. A value in `.env` has no effect, because WordPress reads it with `getenv()`. ([#440])
- Error reporting. A class in `app/` that implements `Studiometa\Foehn\Contracts\ExceptionReporter` is a reporter: discovery finds it, with no attribute and no config key. `Studiometa\Foehn\report($e, $context)` gives an exception that the code caught to each reporter, with `source: report`, and never throws. An exception that implements `Contracts\ProvidesContext` adds its own context. Each exception object reaches each reporter once per request, and a reporter that throws or warns does not break the request. Uncaught exceptions, fatal errors and warnings never reach the reporters. See [Error Reporting](https://studiometa.github.io/foehn-framework/guide/error-reporting). ([#447])
- The reporters also get each `Exception` that WP-CLI catches around a command, with `source: wp-cli`, in production too: under WP-CLI, Føhn now installs its WP-CLI logger when the error recorder runs or a reporter exists. ([#447])
- The entries of `wp foehn errors` have the fields `handled` and `source`. An exception given to `report()` or caught by WP-CLI is recorded as handled, and the text prints `exception, handled (report)`. ([#447])
- The reporters get the exceptions of `#[AsJob]` handlers and `#[AsCron]` classes, with `source: job` or `cron`, `job.class`, `job.hook`, `job.group` and the `action_id` of Action Scheduler. They get the original exception, not the wrapper of Action Scheduler, and Action Scheduler still marks the action failed. When the error recorder runs, `wp foehn errors` shows the exception as `exception, handled (job)` or `handled (cron)`. See [Error Reporting](https://studiometa.github.io/foehn-framework/guide/error-reporting#job-and-cron-failures). ([#450])
- `Config\LoggerConfig` (`app/logger.config.php`) with `logger`: the class of a PSR-3 logger, made by the container. Føhn binds `Psr\Log\LoggerInterface` to it, or to `Logging\ErrorLogLogger`, which writes `[foehn] {message}` to `error_log()` as before. See [Error Reporting](https://studiometa.github.io/foehn-framework/guide/error-reporting#logger). ([#452])
- `SentryReporter` and `OpenTelemetryReporter` in `Studiometa\Foehn\Integrations`: a project sends its reported exceptions to Sentry or OpenTelemetry with a class of one line in `app/`, for example `final class Sentry extends SentryReporter {}`. They use the SDK that wp-sentry, `\Sentry\init()` or the OpenTelemetry autoloader starts, and do nothing without it. Install `sentry/sentry` or `open-telemetry/api` yourself: Føhn only suggests them. ([#451])
- The Sentry and OpenTelemetry reporters trace each run of an `#[AsJob]` handler and an `#[AsCron]` class. Sentry gets a transaction (op `queue.process` or `cron.run`, named after the handler class), or a child span when a transaction already runs. OpenTelemetry gets a `CONSUMER` span `process {hook}` with the messaging attributes of Action Scheduler. A failed run has an error status, and its exception links to the run. Without the reporter or the SDK, nothing is traced. See [Error Reporting](https://studiometa.github.io/foehn-framework/guide/error-reporting#traces-of-jobs-and-crons). ([#459])
- `#[AsCron(monitor: true)]` sends Sentry cron check-ins for each run: in progress, then ok or error. The monitor has the schedule of the attribute and the site timezone, and Sentry makes it on the first run. `true` takes the slug from the hook name, a string is the slug. Each monitor uses Sentry quota, so set it on the crons that need an alert. An interval below one minute, a slug that Sentry does not accept, or a hook with no letter or digit to make a slug from is a discovery problem, and the cron runs with no monitor. See [Sentry Cron Monitors](https://studiometa.github.io/foehn-framework/guide/cron#sentry-cron-monitors). ([#459])
- `Contracts\TracesJobs`: a discovered reporter that implements it runs each job and cron inside its own trace. ([#459])
- `wp foehn verify --profile=production` has an `error-reporting` check. It fails when a `SentryReporter` has no Sentry client with a DSN, or an `OpenTelemetryReporter` has no OpenTelemetry SDK. It warns when the site has no reporter and no Sentry client. Set the `OTEL_*` variables for WP-CLI too, not only for PHP-FPM. ([#458])
- The starter runs Mago: `composer analyse` checks `theme/app/` against `vendor/` with no baseline, and `composer lint` and `composer fix` check and correct the PHP style. After `composer update`, `composer analyse` lists each class that uses a Føhn class, interface or method that the update removed or changed. To add it to a project made from an older starter, require `carthage-software/mago` and `php-stubs/wordpress-stubs` as dev dependencies, allow the `carthage-software/mago` plugin, and copy `mago.toml` and the `analyse`, `lint` and `fix` scripts from the starter. ([#460])
- `vendor/studiometa/foehn/stubs/wordpress-constants.php` declares the WordPress constants that `php-stubs/wordpress-stubs` leaves out (`HOUR_IN_SECONDS`, `DAY_IN_SECONDS`, `OBJECT`, `ARRAY_A` and the others), so that static analysis of a theme knows them. ([#460])
- `wp foehn upgrade` prints the `CHANGELOG.md` entries of the Føhn versions after `--from=<version>`, up to the installed version, oldest version first, grouped by version and section. Without `--from`, it reads the old version from the `composer.lock` of the last Git commit: run it after `composer update` and before you commit the lock. `--breaking` prints only the `**Breaking:**` entries, and `--format=json` prints a list of `{version, section, breaking, text}` for an agent. See [CLI Commands](https://studiometa.github.io/foehn-framework/guide/cli-commands#upgrade). ([#461])
- `studiometa/foehn`, `studiometa/foehn-acf`, `studiometa/foehn-places`, `studiometa/foehn-search` and `studiometa/foehn-installer` contain `CHANGELOG.md`. When WordPress does not boot after an update, read `vendor/studiometa/foehn/CHANGELOG.md`. ([#461])
- `vendor/studiometa/foehn/rector/upgrade.php`: one Rector config that applies the mechanical part of the breaking changes since the old version of a project. It includes the set of each release (`rector/<version>.php`). A set changes only code from before its release, so you do not give the old version, and a second run changes nothing. Install `rector/rector` 2 as a dev dependency of the project, and run `vendor/bin/rector process --config=vendor/studiometa/foehn/rector/upgrade.php theme/` after `composer update`. The sets import names: the first run also replaces the fully qualified class names of the project with `use` statements. Each breaking entry says whether `rector/upgrade.php` applies it. See [Upgrading](https://studiometa.github.io/foehn-framework/guide/upgrading). ([#462])
- `studiometa/foehn` conflicts with `rector/rector` before 2.0 and from 3.0, the versions that its Rector rules do not support. Rector is not a dependency of `studiometa/foehn`. ([#462])
- The `foehn` skill has an `upgrading` reference: the procedure to update Føhn in a project, with `wp foehn upgrade`, `rector/upgrade.php`, `composer analyse`, the `problems` of `wp foehn inspect`, the tests and `wp foehn agents-md`. The Føhn block of `AGENTS.md` tells an agent to read it before an update. Run `wp foehn agents-md` to add the line to the block of the project. See [Upgrading](https://studiometa.github.io/foehn-framework/guide/upgrading). ([#463])
- The `web/wp-content/mu-plugins/00-loader.php` that `foehn-installer` generates now loads each folder of `web/wp-content/mu-plugins/`, sorted by name, before the files of the project `mu-plugins/` directory. In each folder, it loads `<folder>/<folder>.php`, or else the first top-level PHP file with a `Plugin Name:` header. So a Composer package installed as a must-use plugin, such as `humanmade/s3-uploads` or `woocommerce/action-scheduler`, now runs. To install one, add its name to the `web/wp-content/mu-plugins/{$name}/` entry of `extra.installer-paths` in `composer.json`, and put this entry before the `web/wp-content/plugins/{$name}/` entry, because `composer/installers` uses the first entry that matches. The installer now also writes the loader when the project has no `mu-plugins/` directory. ([#466])

### Changed

- The runtime image keys the nginx cache of `/wp-content/uploads/` and `/_image/` on `$proxy_host$uri` (before: `$scheme$proxy_host$uri` for `/_image/`, and the default key for the media). A project with its own nginx rules for these paths must use `proxy_cache_key $proxy_host$uri;`, a zone with `levels=1:2`, and `rewrite … break` with a `proxy_pass` without a URI, so that Føhn finds the cache files. The first request for each object after the update goes to the bucket again. ([#443])
- In the runtime image, the nginx workers run as `application`, the user of PHP-FPM, so PHP can delete the nginx cache files. ([#443])
- **Breaking:** `BucketOrigin` moves from `Studiometa\Foehn\PageCache\ServerConfig` to `Studiometa\Foehn\Helpers`. Change its imports. `rector/upgrade.php` applies this change. ([#443])
- **Breaking:** `FoehnConfig` keeps `debug`, `hooks` and `cliNamespace` only. The other values move to config classes of their own, each in its own file in `app/`. A file for one environment, such as `trace.staging.config.php`, now changes that config only, so a `foehn.local.config.php` no longer copies every value of `foehn.config.php`. Move each value of `app/foehn.config.php` and of its environment files to the new file: ([#444])
  | Old `FoehnConfig` parameter                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            | New class and parameter                     | New file                       |
  | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------- | ------------------------------ |
  | `discoveryCacheStrategy`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               | `DiscoveryConfig::$cacheStrategy`           | `discovery.config.php`         |
  | `discoveryCachePath`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   | `DiscoveryConfig::$cachePath`               | `discovery.config.php`         |
  | `imageTransformer`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     | `ImageConfig::$transformer`                 | `image.config.php`             |
  | `recordErrors`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         | `ErrorsConfig::$recordErrors`               | `errors.config.php`            |
  | `recordBrowserErrors`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  | `ErrorsConfig::$recordBrowserErrors`        | `errors.config.php`            |
  | `traceRequests`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        | `TraceConfig::$traceRequests`               | `trace.config.php`             |
  | `blockPublicationOnAccessibilityIssues`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                | `PrepublishChecksConfig::$blockPublication` | `prepublish-checks.config.php` |
  | The methods move with them: `isDiscoveryCacheEnabled()` and `getDiscoveryCachePath()` are `DiscoveryConfig::isCacheEnabled()` and `getCachePath()`, and `recordsErrors()`, `recordsBrowserErrors()` and `tracesRequests()` are on `ErrorsConfig` and `TraceConfig`. A class that read one of these values from `FoehnConfig` injects the new config. `rector/upgrade.php` applies part of this change: it moves a read on a config from the container to the new config, for example `Kernel::get(FoehnConfig::class)->recordErrors` to `Kernel::get(ErrorsConfig::class)->recordErrors`, also with `$kernel->getFoehnConfig()`, `$kernel->get()` and `Tempest\Container\get()`. Move the arguments of `new FoehnConfig()` to the new files, and change a read on an injected `FoehnConfig` or on a variable, by hand. |
- **Breaking:** `Kernel::boot()` takes the app path only. Remove the configuration array, and write its values in the config files of the table above (`discovery_cache` and `discovery_cache_path` in `discovery.config.php`, `image_transformer` in `image.config.php`, `record_errors` and `record_browser_errors` in `errors.config.php`, `trace_requests` in `trace.config.php`, `block_publication_on_accessibility_issues` in `prepublish-checks.config.php`, `hooks`, `debug` and `cli_namespace` in `foehn.config.php`). `debug` no longer follows `WP_DEBUG` when it is not set: write `debug: WP_DEBUG` in `foehn.config.php`. `rector/upgrade.php` does not apply this change, because it must write new files. ([#444])
- Jobs and crons run through the named methods `Studiometa\Foehn\Jobs\JobRunner::runJob()` and `runCron()`, which Føhn registers with `add_action()` in place of closures. An OpenTelemetry hook on these methods watches each run. ([#450])
- The duplicate section warning and the refused image transform (with `WP_DEBUG` on) go to the PSR-3 logger. A section that fails to render goes to `report()` with the `sections` context, and to the logger. The page cache drop-in keeps `error_log()`, because it runs before the container. With the default logger, the lines in the PHP log do not change. ([#452])
- **Breaking:** the verification report has schema `2`. A check can have the status `warn`, which does not fail the report, and the summary counts it as `warned`. A tool that reads the report must accept the new schema. `rector/upgrade.php` does not apply this change, because it changes behavior, not code. ([#458])
- `wp foehn salts:generate` no longer stops with an error when keys are set. Without `--force`, it writes only the keys that are missing, empty or still start with `change-me-`, and keeps the others. When all eight are set, it writes nothing and exits with status `0`. It now also runs in production without `--force`, because it changes no key that is set, so a deploy script can run `wp foehn salts:generate --yes` on each deploy. `--force` still rotates all eight keys, after a confirmation that `--yes` skips. The starter README and the deploy script of the demo now run it in the release step. See [Security Keys](https://studiometa.github.io/foehn-framework/guide/cli-commands#security-keys). ([#465])

### Removed

- **Breaking:** `FoehnConfig::fromArray()`. Write each value in its config file, as for the array of `Kernel::boot()`. `rector/upgrade.php` does not apply this change, because it must write new files. ([#444])
- **Breaking:** `Kernel::getFoehnConfig()`. Get each config from the container, for example with constructor injection of `DiscoveryConfig`, or with `Kernel::get(FoehnConfig::class)`. `rector/upgrade.php` applies this change: `$kernel->getFoehnConfig()` becomes `$kernel->get(FoehnConfig::class)`. ([#444])

### Fixed

- The installer removes `web/wp/wp-content/` (or the `wp-content/` of the `wp-dir` you set) on each `composer install` and `composer update`. `johnpbloch/wordpress` puts Akismet, Hello Dolly and the Twenty themes there, and the web server served them. WordPress does not read this directory, because `WP_CONTENT_DIR` is `web/wp-content/`, which the installer does not touch. You can remove the `rm -rf ./web/wp/wp-content` command from the `post-install-cmd` and `post-update-cmd` scripts of your `composer.json`. ([#464])

### Security

- The media proxy and the image transforms of the runtime image no longer send to the browser the headers of OVH Object Storage and RustFS: `x-amz-replication-status`, `x-amz-meta-mtime`, `x-amz-meta-server-side-encryption`, `x-request-id` and `x-rustfs-effective-ec-block-size`. A project with its own nginx rules for the bucket can add the same `proxy_hide_header` lines (see the images guide) ([#467])

### Dependencies

- `studiometa/foehn` requires `psr/log` `^3`. ([#452])
- Update dependency carthage-software/mago to ~1.64.0 ([#445])
- Update places devDependencies ([#424])

[#424]: https://github.com/studiometa/foehn-framework/pull/424
[#440]: https://github.com/studiometa/foehn-framework/pull/440
[#443]: https://github.com/studiometa/foehn-framework/pull/443
[#444]: https://github.com/studiometa/foehn-framework/pull/444
[#445]: https://github.com/studiometa/foehn-framework/pull/445
[#447]: https://github.com/studiometa/foehn-framework/pull/447
[#450]: https://github.com/studiometa/foehn-framework/pull/450
[#451]: https://github.com/studiometa/foehn-framework/pull/451
[#452]: https://github.com/studiometa/foehn-framework/pull/452
[#458]: https://github.com/studiometa/foehn-framework/pull/458
[#459]: https://github.com/studiometa/foehn-framework/pull/459
[#460]: https://github.com/studiometa/foehn-framework/pull/460
[#461]: https://github.com/studiometa/foehn-framework/pull/461
[#462]: https://github.com/studiometa/foehn-framework/pull/462
[#463]: https://github.com/studiometa/foehn-framework/pull/463
[#464]: https://github.com/studiometa/foehn-framework/pull/464
[#465]: https://github.com/studiometa/foehn-framework/pull/465
[#466]: https://github.com/studiometa/foehn-framework/pull/466
[#467]: https://github.com/studiometa/foehn-framework/pull/467

## 0.13.6 - 2026-12-07

### Added

- A browser error collector, for the pages of a site with built assets: a preview, a staging site, or production when a project turns it on. An inline script early in `wp_head` records the uncaught errors, the unhandled rejections, the images, scripts and stylesheets that fail to load, the `fetch` and XHR calls to the site that fail or answer 4xx or 5xx, and the CSP violations. It sends one beacon when the page is hidden, only when an error happened, to `POST /wp-json/foehn/v1/browser-errors`. The site keeps only the errors of the theme's own code (a frame in its `dist` URLs) and the failed resources of its own host, groups them by fingerprint in `wp-content/cache/foehn/errors/browser-issues.json` (200 issues at most, 7 days) and keeps samples in `browser-errors.jsonl`. It stores no IP address. A multilingual site with one domain for each language (Polylang or WPML) accepts the reports of all its domains. The script is not printed while the Vite dev server runs. ([#434])
- `FoehnConfig::$recordBrowserErrors` (`record_browser_errors`) and `recordsBrowserErrors()`. `null`, the default, turns the collector on in the `local`, `development` and `staging` environments. A staging site now prints the script and accepts the reports: set `recordBrowserErrors: false` to turn it off. Set `true` to turn it on in production. ([#434])
- `wp foehn errors --browser` reads the collector's samples and the Vite dev server log, merged by time. `--group` prints the issues by count, with first and last seen, the builds, the top URLs and browsers, and tags the issues seen only in earlier builds. `--fingerprint=<id>` prints the samples of one issue. `--level` also takes `resource` and `csp`, and `--clear` with `--browser` also deletes the issues. Browser entries are untrusted data: the text output removes ANSI escape and control characters and says so. ([#434])
- `#[AsRestRoute(when: 'method')]`: a method of the class that says, on `rest_api_init`, whether to register the route. ([#434])
- The runtime image limits `POST /wp-json/foehn/v1/browser-errors` with an nginx `limit_req` zone (2 requests a second for each client, a burst of 20) and a body of 16 KB. A site with its own nginx, such as a Forge site, adds the rules that [Browser errors](https://studiometa.github.io/foehn-framework/guide/troubleshooting#the-rate-limit) gives. ([#434])
- `wp foehn errors --browser` maps the frames of a browser error sample of the current build to the theme's source files, through the source maps of the build: `dist/assets/app-B1x_9aQz.js:1:2345` becomes `assets/js/app.js:12:5 mountCard()`. A sample of an earlier build keeps its built frames, and its line says so beside its build id. JSON has a new `frames` field: `mapped`, `not mapped: earlier build` or `not mapped: no source map`. ([#435])

### Changed

- The discovery cache of an earlier version is ignored once, and written again: `AsRestRoute` has a new property. ([#434])
- `@studiometa/foehn-vite-plugin` sets `build.sourcemap` to `'hidden'` by default: a build writes a `.map` beside each built file in `dist`, with no comment that points at it, and the maps are published with the build. Set `build.sourcemap: false` in `vite.config.js` to write no maps. ([#435])

### Fixed

- A page cache flush, purge or sweep that runs while another request writes or deletes a cached page no longer emits a PHP warning (`rmdir(): Directory not empty`, `unlink(): No such file or directory`). An error tracker reported these warnings as errors. The page written during the flush stays, and the operation goes on. ([#430])
- A page cache write that a flush interrupts no longer emits a PHP warning. The page is not stored, and the next request renders it again. ([#430])
- A page cache hit whose file a flush deletes after the lookup is now a miss, and WordPress renders the page. Before, PHP sent an empty response with a `200` status. ([#430])

### Dependencies

- `studiometa/foehn` requires `spatie/sourcemaps-lookup` `^1.0`. ([#435])

[#430]: https://github.com/studiometa/foehn-framework/pull/430
[#434]: https://github.com/studiometa/foehn-framework/pull/434
[#435]: https://github.com/studiometa/foehn-framework/pull/435

## 0.13.5 - 2026-12-07

### Dependencies

- Update demo devDependencies ([#410])

[#410]: https://github.com/studiometa/foehn-framework/pull/410

## 0.13.4 - 2026-12-07

### Dependencies

- Update starter devDependencies ([#411])

[#411]: https://github.com/studiometa/foehn-framework/pull/411

## 0.13.3 - 2026-12-07

### Dependencies

- Update JS-DevTools/npm-publish action to v4.1.6 ([#429])
- Update dependency carthage-software/mago to ~1.63.0 ([#425])
- Update vite-plugin devDependencies ([#421])

[#421]: https://github.com/studiometa/foehn-framework/pull/421
[#425]: https://github.com/studiometa/foehn-framework/pull/425
[#429]: https://github.com/studiometa/foehn-framework/pull/429

## 0.13.2 - 2026-12-07

### Security

- The runtime image sends `X-Content-Type-Options: nosniff` on every response, at the nginx `server` level: pages, static files of the theme and of WordPress, media, image transforms and errors. A browser then does not read a file with a wrong `Content-Type` as HTML or as a script. nginx hides the copy that PHP sends, so a page has the header once. Remove `add_header X-Content-Type-Options` from `config/nginx/` if a project set it there. ([#428])
- The nginx page cache snippet sends `X-Content-Type-Options: nosniff` on every hit. A hit then has the header, although its location drops the `add_header` lines of the `server` level. Run `wp foehn cache:config --server=nginx --write` and reload nginx. A project can remove `X-Content-Type-Options` from `responseHeaders`. When `responseHeaders` lists it, the snippet sends that value in place of its own, so a hit has the header once. ([#428])
- `GlideRoute` sends `X-Content-Type-Options: nosniff` with a transform that PHP builds, and with its 400 and 404, for servers without the nginx rule. ([#428])
- A project with its own nginx config should add `add_header X-Content-Type-Options nosniff always;` and `fastcgi_hide_header X-Content-Type-Options;` to its `server` block. Do not add an `add_header` in the media or `/_image/` location: a location with its own `add_header` loses the `add_header` lines of the `server` level. ([#428])

[#428]: https://github.com/studiometa/foehn-framework/pull/428

## 0.13.1 - 2026-12-07

### Fixed

- The runtime image keeps each built image transform of `/_image/` in the nginx cache of the media proxy for 30 days. Before, each request went to the bucket. The cache key is the object path, so another order of the arguments, or an extra argument, uses the same entry. Only a `200` is kept: a transform that is not built yet still goes to PHP. A project changes nothing ([#427])
- The media proxy and `/_image/` of the runtime image ignore the `Cache-Control`, `Expires` and `Set-Cookie` of the bucket for the nginx cache. Before, a bucket that sent `max-age=3600` (Tigris) made nginx go back to the bucket for each media after one hour. The browser gets the same headers as before ([#427])
- The media proxy and `/_image/` of the runtime image no longer send the headers of the storage provider to the browser: `x-amz-acl`, `x-amz-content-sha256`, `x-tigris-*` and `Server-Timing` ([#427])
- The media proxy and `/_image/` of the runtime image no longer send `X-Uploads-Cache` and `X-Foehn-Image-Cache`. A `location` with its own `add_header` loses every `add_header` of the `server` level, so a header that a project adds in `config/nginx/` was not sent with the media and the images. The cache status is now at the end of each access log line of the two locations (`cache=HIT`). A tool that reads one of the two headers must read the log instead ([#427])

[#427]: https://github.com/studiometa/foehn-framework/pull/427

## 0.13.0 - 2026-12-03

### Changed

- **Breaking:** the placeholder of `foehn_section(…, lazy: true)` now mounts `data-component="Defer"` instead of `LazyInclude`, which `@studiometa/ui` 2.0 removed. A project needs `@studiometa/ui` 2.0 (`2.0.0-rc.4` or later, with `@studiometa/js-toolkit` 4), where `@studiometa/ui/autoload` registers `Defer`. A project that stays on `@studiometa/ui` 1.x must register a component named `Defer` itself, for example a subclass of `LazyInclude` with `name: 'Defer'` in its `config`. Replace `registerComponent(LazyInclude)` with `registerComponent(Defer)`, and `LazyInclude` with `Defer` in CSS selectors and tests that target the placeholder. ([#403])
- The starter uses `@studiometa/ui` `2.0.0-rc.4` (npm and Composer) and `@studiometa/js-toolkit` 4: `theme/assets/js/app.js` calls `registerManifest()` and `defineManifest()` has no `packageName`. A project created from the starter makes the same changes to move to `@studiometa/ui` 2.0. ([#403])
- The `studiometa/ui` suggestion of `studiometa/foehn` now names 2.0. ([#403])

### Fixed

- `wp foehn errors` records again the `Exception` that a WP-CLI command throws, the callbacks of `wp cron event run` included. WP-CLI 3 catches it and prints `Error: <class>: <message>`, so PHP's exception handler did not see it. Føhn now reads it from the WP-CLI logger. The debug log still has no entry for it ([#402])
- With uploads in a bucket, `GlideTransformer` writes each image transform with the ACL of the uploads (`public-read`, or `S3_UPLOADS_OBJECT_ACL`), and no longer `private`. nginx can then serve `/_image/` from the bucket without PHP. The results written private before stay private: delete `cache/glide/` in the bucket, or set their ACL (see the Images guide) ([#408])
- The Images guide shows the nginx rule that serves `/_image/` from a bucket and falls back to PHP ([#408])
- The `/_image/` URLs of `GlideTransformer` no longer get the language of WPML or Polylang (`/en/_image/…`), which returned 404 on the pages in a language that is not the default. With a domain or a subdomain for each language, the URL keeps the host of the page. A project that added an nginx rewrite from `/<lang>/_image/` to `/_image/` can remove it. ([#409])

[#402]: https://github.com/studiometa/foehn-framework/pull/402
[#403]: https://github.com/studiometa/foehn-framework/pull/403
[#408]: https://github.com/studiometa/foehn-framework/pull/408
[#409]: https://github.com/studiometa/foehn-framework/pull/409

## 0.12.3 - 2026-12-03

### Changed

- The demo moves to https://foehn-demo.ikko.dev, on a Laravel Forge server: `packages/demo/config/forge/` holds its `site.json`, load balancer, Nginx rules for the bucket and deployment script. `WP_HOME`, `robots.txt` and `security.txt` use the new origin. ([#398])

[#398]: https://github.com/studiometa/foehn-framework/pull/398

## 0.12.2 - 2026-12-02

### Added

- `image_sources(image, { widths, sizes, fm, crop, cover })` gives `src`, `srcset` and `sizes` for an eager image, one candidate for each width, through the image transformer. Each width is rounded up to the grid of `GlideConfig`, and its `w` descriptor is the width of the file: without `crop`, the transform is `fit=max` and a width larger than the original is advertised at the original width. `cover` makes `sizes` larger for an image in an `object-fit: cover` box. For a type that the transformer does not support, `srcset` and `sizes` are `false` and `src` is the original URL. ([#394])
- `figure_glide_attr(image, { fit, fm })` gives the `attr` of `@ui/Figure/Figure.twig` that mounts `FigureGlide` of `@studiometa/ui` 2.0.0-rc.4, with the `step` and `maxSize` of `GlideConfig`. It gives an empty array for a type that `GlideTransformer` does not support, or with another transformer. ([#394])
- `GlideTransformer` supports JPEG, PNG and WebP, and AVIF when the Glide driver can read and write it. ([#393])
- `GlideTransformer::config()` gives its `GlideConfig`. ([#393])

### Changed

- `image_url()` also accepts an `ImageData`, its array, and an ACF image array. ([#394])
- **Breaking:** `ImageTransformer` has a new method, `supports(string $mimeType): bool`. A class that implements `ImageTransformer` must add it, and return `true` only for the media types it can transform. ([#393])
- `image_url()` returns the original URL of an image of a type that the transformer does not support, such as an SVG or a GIF. For a plain URL, the file extension gives the type. ([#393])
- `ContentImageHooks` keeps the tag that WordPress wrote for an attachment of a type that the transformer does not support. An SVG in content no longer gets a transformer URL that answers 404, and an animated GIF keeps its animation. ([#393])

### Fixed

- `ContentImageHooks` no longer makes a small image larger, and its `srcset` gives the real width of each file. Each URL now has `fit=max`, so Glide does not enlarge the original: a 320 px original was served as a 400 px file and advertised as `320w`. A width larger than the original is advertised once, at the width of the original. Each width is rounded up to the grid of `GlideConfig` before its descriptor is written. ([#393])

[#393]: https://github.com/studiometa/foehn-framework/pull/393
[#394]: https://github.com/studiometa/foehn-framework/pull/394

## 0.12.1 - 2026-12-02

### Fixed

- The `-db` image starts its database again on a site updated to 0.12.0. The new base image gives the `mysql` user another uid, so MariaDB could not read the data files that the earlier image wrote, and the site did not start. At boot, the image now gives a data directory that belongs to another user back to `mysql`. A project does not have to do anything. ([#388])

[#388]: https://github.com/studiometa/foehn-framework/pull/388

## 0.12.0 - 2026-12-02

### Added

- `@places/Map.twig` accepts a `cluster` value: the options of `MapboxCluster` (`clustersPaint`, `clusterCountLayout`, `unclusteredPointPaint`, `clusterRadius` and the others), written as `data-option-*` attributes. Without it, the map keeps the defaults of `@studiometa/ui-mapbox`. ([#380])
- `Purger::pause()` runs a bulk write with the page cache purges paused. While the callback runs, each purge hook (posts, terms, `foehn/page_cache/flush`, the flushing options, ACF options pages) records that something changed, and queues no URL and deletes no file. When the callback returns or throws, and something changed, the whole cache is emptied once. A nested pause empties the cache only when the outermost one ends. `pause()` returns whether something changed, and `pause($callback, commit: false)` records without emptying the cache, for a job that runs in batches over several requests and flushes itself at the end. `Purger::isPaused()` tells a warmer that listens to purges that it can skip its work. ([#384])
- The `foehn/page_cache/pause` and `foehn/page_cache/resume` actions pause and resume the purges from code with no `Purger` reference. `foehn/page_cache/resume` empties the cache as the end of `pause()` does. A pause that is still open on `shutdown` empties the cache as a resume would. ([#384])
- The demo migration `AddFrenchTranslation` runs the seeders in `Purger::pause()`. ([#384])
- `ViteManifest::preloadFonts($entry, formats: ['woff2'], only: [])` preloads the web fonts of a Vite entry. It prints `<link rel="preload" as="font" crossorigin>` with the hashed URL of each font in `wp_head`, before the stylesheets, through the `wp_preload_resources` filter, so the text does not move when the font arrives. `only` takes `fnmatch()` patterns of the source file names, to preload only the fonts of the top of the page. Nothing is preloaded while the dev server runs. Call it in `wp_enqueue_scripts`, after `enqueue()`. ([#385])
- `@studiometa/foehn-vite-plugin` adds to each CSS entry of the manifest the `assets` array of the files its stylesheet references, such as fonts, when Vite does not write it (Vite 6 and 7). Build the theme again to preload the fonts of a CSS entry. ([#385])

### Changed

- Demo: the venue map draws its clusters and places in the style of the site, ink on white with a hairline edge, and not as large black discs. ([#380])
- **Breaking:** `wp foehn cache:clear --url=<url>` is now `wp foehn cache:clear --page=<url>`. `--url` is a global argument of WP-CLI, so WP-CLI kept it and the command emptied the whole cache. Replace `--url=` with `--page=` in deploy scripts and cron jobs ([#381])
- **Breaking:** `wp foehn salts:generate --path=<path>` is now `wp foehn salts:generate --file=<path>`. `--path` is a global argument of WP-CLI, so WP-CLI looked for WordPress at that path and the command did not run. Replace `--path=` with `--file=` ([#381])
- The runtime image installs WP-CLI 3.0.0, the published phar with its SHA-512 sum pinned in the Dockerfile, in place of a 2.12 phar built from `wp-cli-bundle`. WP-CLI 3 runs `wp plugin` and `wp theme` commands in the admin context, and skips `wp cron event run --due-now` while the `doing_cron` lock is held. See the [WP-CLI 3.0.0 release notes](https://make.wordpress.org/cli/2026/12/01/wp-cli-v3-0-0-release-notes/) ([#381])
- The ddev configuration of the starter and the demo installs WP-CLI 3.0.0 with a pinned SHA-512 sum, in place of a 2.12 phar built in `prepend.Dockerfile.wp-cli`. A project created from the starter can replace its `.ddev/web-build/` files with the starter's, and delete `prepend.Dockerfile.wp-cli` ([#381])
- WP-CLI 3 catches an `Exception` that a WP-CLI command throws, a callback of `wp cron event run` included, and prints it as `Error: <class>: <message>`. `wp foehn errors` and `debug.log` then have no entry for it. Read the output of the command, or the container log for the cron of the runtime image ([#381])

### Fixed

- Demo: a project page no longer scrolls sideways on a 320 px screen. The gallery is one column below 48rem. ([#380])

### Dependencies

- The starter updates its devDependencies: `@studiometa/oxlint-config` 0.3.1, `oxlint` 1.95.0, `oxfmt` 0.80.0 and `vite` 8.4.0. `@studiometa/oxlint-config` 0.3.1 needs `oxlint` 1, so a project that updates the config alone must update `oxlint` too ([#386])
- The admin geocoder of `studiometa/foehn-places` is built with `@studiometa/js-toolkit` 4.0.0-rc.3 and `@studiometa/ui-mapbox` 2.0.0-rc.3 ([#386])

[#380]: https://github.com/studiometa/foehn-framework/pull/380
[#381]: https://github.com/studiometa/foehn-framework/pull/381
[#384]: https://github.com/studiometa/foehn-framework/pull/384
[#385]: https://github.com/studiometa/foehn-framework/pull/385
[#386]: https://github.com/studiometa/foehn-framework/pull/386

## 0.11.6 - 2026-12-01

### Added

- The demo is in French as well as in English: every page, project, journal post, testimonial and venue, and the series, tags, types and regions, have a French translation under `/fr/` that Polylang links to the English one. Each language has its own header, footer and legal menus. ([#367])
- The theme strings of the demo use the `demo-theme` text domain, with a French translation in `theme/languages/`. `theme/languages/update.sh` extracts the strings of the PHP classes and of the Twig templates. ([#367])
- The site search of the demo finds the venues. `Demo\Search\PlaceDocument` indexes each venue with its address, city, country and opening hours, so a search with a typo such as "galery" finds the galleries, in English and in French. The search page shows the venues in a group of their own, and a venue row shows its city. ([#375])
- `studiometa/foehn` and `studiometa/foehn-places` ship a French translation of their strings, in `languages/`, and load it in the locale of the request. With Polylang, a French page shows the lazy section placeholder, the login error and the place locator in French. A project that translated these strings with the `gettext` filter can remove that code. ([#374])
- `Studiometa\Foehn\Translations\TextDomain` loads the `.mo` file of a Composer package with `load_textdomain()`, on `init` and again on `change_locale`. A project can replace this file: when `WP_LANG_DIR/plugins/<domain>-<locale>.mo` is readable, `TextDomain` loads it, and not the file of the package. ([#374])
- `scripts/translations.sh` writes the `.pot` file of each package from its PHP classes and Twig templates, and updates its `.po` and `.mo` files. It runs in Docker. ([#374])
- Release migrations. A class that implements `Studiometa\Foehn\Contracts\MigratesUp` has a `$name` (`Y-m-d_snake_name`) and `up()`, and changes the data of a site once: a renamed meta key, a moved option, an index to build again. Discovery finds it in `app/Migrations/` with no attribute. `up()` must be idempotent. ([#379])
- `wp foehn migrate` runs the migrations that have not run on the site, in natural order of their name, and records each one in the `foehn_migrations` option. It stops with exit status 1 at the first migration that fails, when two migrations have the same name, and while another run holds the lock. `--dry-run` lists the pending migrations. In production, it needs `--force`. Add `wp foehn migrate --force` to the release step of each deploy, before `wp foehn verify --profile=production`: the runtime image does not run migrations when a container starts. ([#379])
- `wp foehn migrate:status` lists each migration as run, with the time, or pending, and the recorded names that no class has. ([#379])
- `wp foehn make:migration <name>` writes `app/Migrations/<Name>.php`, with the date of today in the name. ([#379])
- `wp foehn verify --profile=production` has a `migrations-pending` check, which fails while a migration has not run on the site. ([#379])
- `wp foehn inspect migrations` lists the migrations with their state, and `wp foehn inspect problems` reports two migrations with the same name. ([#379])
- The starter has an empty `theme/app/Migrations/` directory, and its README gives the release step. The demo brings a site seeded by an earlier release to its French translation in the migration `2026-12-01_add_french_translation`, and its deploy runs `wp foehn migrate --force`. The Fly entrypoint of the demo seeds only an empty volume, and no longer seeds a volume again when the seeders change. ([#379])
- The text search (`q`) of the place archive uses the Loupe index of `studiometa/foehn-search` when the package is installed and `place` has a search document. A typo still finds a place, and the places come in order of relevance, or nearest first with `near`. Without the package, or without a search document for `place`, the substring match stays. `foehn-places` suggests `foehn-search` and does not require it. ([#376])
- `SearchQuery::idsOf()` of `studiometa/foehn-search` gives the ids of the posts of one post type that match a search, in the index of the current language, the most relevant first. `SearchIndex::ids()` takes an optional post type. ([#376])
- The venue locator of the demo uses the search index: `/venues/?q=galery` finds the galleries. ([#376])

### Changed

- The venue locator of the demo has the design of the projects index: the count and the list and map switch in the masthead, the filters of the projects index, one row per venue, the pagination of the theme, and a full-width map. ([#367])
- The demo route `/wp-json/demo/v1/projects` and `wp app projects:stats` list the projects of one language: the default language, or the one of `?lang=` for the route. ([#367])
- The `Multilingual` contract has `switcher()`, which gives the language switcher of the current request. `languages()` gives its items. Polylang implements it with `pll_the_languages()`. ([#372])
- `Multilingual::url()` takes only a language and gives its home page. A project that called `url($language, $object)` must use `translations()` and the permalink of the translation. ([#372])
- The headers of the demo and of the starter show the current language and the languages that translate the page. They show no switcher when only the current language is left. ([#372])
- The templates of the starter print English texts with the `starter-theme` text domain, and the starter ships their French translation in `theme/languages/fr_FR.mo`. `ThemeHooks` loads it with `load_theme_textdomain()`. Before, the templates printed French texts in each language. `theme/languages/update.sh` writes `starter-theme.pot` and updates the `.po` and `.mo` files. ([#374])
- The menu locations of the starter have English descriptions: "Primary menu", "Footer menu" and "Legal menu". ([#374])
- The lazy section placeholder uses the `foehn` text domain for "Loading…" and "Unable to load this section.". ([#374])
- The place count of `Summary.twig` uses `_n()` with `%d place` and `%d places`. A project that translated `1 place` or `%d places` must translate the new strings. ([#374])
- `PlacesView::distance()` translates its units and uses the decimal separator of the locale: `2,4 km` in French. ([#374])

### Fixed

- The FAQ of the demo opens again: the demo renders it with the `Disclosure` template of `studiometa/ui` 2.0, the release of its JavaScript. A project that uses `@studiometa/ui` 2.0 in JavaScript must also require `studiometa/ui` 2.0 in Composer. ([#367])
- `languages()` links each language to the same page in that language on the pages that are not a post or a term: a post type archive, a date or author archive, the search and the posts page. Before, these pages linked to the home page of the language. ([#372])
- The header of the demo fits a screen 320 to 430 px wide: the logo and the languages are on the first row, the menu wraps on the second, and the search takes the full width of the third. The rows of the projects index put the place and the year under the title on a small screen. The pages no longer scroll sideways. ([#374])

[#367]: https://github.com/studiometa/foehn-framework/pull/367
[#372]: https://github.com/studiometa/foehn-framework/pull/372
[#374]: https://github.com/studiometa/foehn-framework/pull/374
[#375]: https://github.com/studiometa/foehn-framework/pull/375
[#376]: https://github.com/studiometa/foehn-framework/pull/376
[#379]: https://github.com/studiometa/foehn-framework/pull/379

## 0.11.5 - 2026-11-30

### Added

- The starter ships a `renovate.json`. It extends the shared preset `github>studiometa/renovate-config` (3-day release age, automatic merge when the checks pass, dependency dashboard), removes the wait for security updates, and updates the Føhn packages together. A new project gets it with `composer create-project`; an existing project can copy it from the starter and install the Renovate GitHub App. ([#347])
- `#[AsJsonLd(postType: '…')]` adds schema.org JSON-LD to the single pages of a post type: the class implements `JsonLdProviderInterface` and its `nodes()` method returns arrays, `JsonSerializable` objects or objects with `toArray()`. When Rank Math prints its graph, the nodes go in it. Else Føhn prints one `<script type="application/ld+json">` with an `@graph` in `<head>`. See the JSON-LD guide ([#350])
- `JsonLd::add($node)` lets a block, such as a FAQ block, add a node when it renders. Føhn prints these nodes in a second script on `wp_footer`, with or without Rank Math. The theme must call `wp_footer()` ([#350])
- The starter requires `spatie/schema-org` and ships `App\JsonLd\PostJsonLd`, which gives each post a `BlogPosting` node. A project that uses Rank Math sets the schema type of posts to "None" in Rank Math, or deletes the class. The framework only suggests `spatie/schema-org` ([#350])
- Føhn turns on its Polylang adapter when Polylang is active and has a language. The rest of the framework asks the new `Contracts\Multilingual` contract (`defaultLanguage()`, `currentLanguage()`, `adminLanguage()`, `languages()`, `language()`, `translations()`, `url()`), which `Studiometa\Foehn\multilingual()` gives, or `null` on a site with one language. Free Polylang is enough ([#349])
- The `languages()` Twig function and PHP helper give the language switcher of the current page: for each language, its code, its name, the URL of the translation (or the home page of the language when there is none), whether it is current and whether the page is translated in it ([#349])
- With the page cache on, a saved post also purges its translations, the home page of each of their languages, and the home page of its own language, also when it is unpublished ([#349])
- `PageCacheConfig::$hosts` lists the other hosts the site answers on, such as the language subdomains of Polylang, so the page cache stores and serves their pages. A request for any other host is still a bypass ([#349])
- `Setting::string(translatable: true)` stores one value for each language on a settings page: `{name}` for the default language and `{name}_{lang}` for the others. The page edits the language of the admin bar, and `Settings::get()` reads the language of the request, with the value of the default language when the translation is empty. A select (`options`) cannot be translatable ([#349])
- `#[AsPostMeta]` takes a `control` (`text`, `textarea`, `email`, `url`, `tel`, `number`, `select`, `checkbox`), a `label` and `options`: a key with a control gets a native field in a "Fields" meta box on its post type, drawn like a field of `#[AsSettingsPage]`, in the classic and the block editor. A save changes only the keys in the request and checks the nonce and the key's `capability`. Keys without a control get no field, as before. ([#348])
- The block editor checks the accessibility of the content before publication. An **Accessibility** panel of the pre-publish sidebar lists the `core/image` blocks with no alternative text, the images of Føhn block attributes whose attachment has no alternative text, a second level 1 heading, and a jump in heading levels. Apply the new **Decorative** style to a `core/image` block that needs no alternative text. The issues are warnings; set `blockPublicationOnAccessibilityIssues: true` in `FoehnConfig` to refuse publication while they exist ([#352])
- The `headingLevel` block attribute control: a select of the heading levels 1 to 6, stored as an integer. The pre-publish checks read it as the level of a heading the block renders. Give it to each heading level attribute of your blocks ([#352])
- `studiometa/foehn-installer` copies the new `prepublish-checks.js` script into `web/wp-content/foehn/`. Run `composer install` to get it ([#352])
- The new `studiometa/foehn-places` package adds a place locator: a `place` post type and a hierarchical `place_type` taxonomy, with labels and archive slug from `PlacesConfig` (override it in `app/places.config.php`), the `latitude`, `longitude`, `street`, `postal_code`, `city` and `country` meta keys, and `phone`, `email` and `website` when `contactFields` is on. A project extends `Studiometa\Foehn\Places\Models\Place` and maps its subclass with `#[AsTimberModel('place')]`. Add `PlacesHooks::class` to `FoehnConfig::$hooks` to turn on the place meta box and the search, then flush the rewrite rules ([#353])
- The place meta box fills the coordinates and the address from a Mapbox address search, in the content language. The Mapbox token and style are set on **Places → Place locator settings**, or in `PlacesConfig`, which wins and shows the field read-only ([#353])
- `PlaceSearch::current()` gives the search of the place archive: text, radius around `near` with distance ordering, map area (`bbox`) and taxonomy facets counted within the text and position scope. A request that breaks the contract answers `400`. Each single place page gets a JSON-LD node of the type `PlacesConfig::$schemaType` ([#353])
- `Multilingual::isTranslatedPostType()` and `Multilingual::isTranslatedTaxonomy()` tell whether the multilingual plugin translates a post type or a taxonomy. The place search keeps the places of the current language only when the plugin translates `place`, and else searches every place. It checks the terms of a facet in the current language only when the plugin translates the taxonomy ([#353])
- A setting whose option a `pre_option_{$option}` filter sets shows the value read-only on its settings page ([#353])
- Every block, core blocks included, can show only between two dates: a "Schedule" panel in the block inspector sets its `visibleFrom` and `visibleUntil` attributes, read in the site time zone. With the page cache on, a stored page that renders a scheduled block is purged on the `foehn_cron_heartbeat` WordPress cron event once a date has passed, at most one real cron step later, with no Action Scheduler necessary. Run `composer install` to copy the panel script into `web/wp-content/foehn/schedule.js`. ([#351])
- A new package, `studiometa/foehn-search`: a native search with typo tolerance and relevance, from Loupe and SQLite, with no licence and no external service. It needs the `pdo_sqlite` (SQLite 3.35 or later) and `intl` extensions, which the runtime image has ([#355])
- `#[AsSearchDocument(postType: '…')]` makes the published posts of a post type searchable, through a class that turns a post into a document. `Document::fromPost()` gives the title, the excerpt, the content as plain text, the term names of the public taxonomies and the date ([#355])
- The index follows each save, trash, delete and term change, through an `#[AsJob]` job, and `wp foehn-search reindex` rebuilds it. It lives in `storage/search` in the project root, outside the web root ([#355])
- The search page gets every match from the index as `post__in`, in order of relevance, so taxonomy filters, pages and `Facets` counts work as on any archive. An empty search gives no result ([#355])
- `SearchGroups` gives the results grouped by post type, with a "see all" URL for each ([#355])
- `GET /wp-json/foehn-search/v1/suggestions?q=` gives the best five matches in the language of the page, with a short `Cache-Control` ([#355])
- Each language has its own index, from the `Multilingual` contract ([#355])
- `studiometa/foehn-places` renders the place archive: `PlacesHooks` registers the `@places` Twig namespace (`templates/places/` of the child theme, then of the parent theme, then the package) and `@places-pkg` (the package only). The templates render the filter form, the facets, the address search, the summary, the list and map view switch, the list, the clustered map, the popup, the empty state and the pagination. A theme declares four sections, `place-filters`, `place-summary`, `place-results` and `place-pagination`, and passes `PlaceSearch::current()` as `result` and `PlacesView` as `places`. See the place locator guide ([#354])
- The place templates emit declarative markup for `@studiometa/ui@next` and `@studiometa/ui-mapbox@next`: a filter change, an address result or Search this area updates the four sections with `Fetch` and keeps a normal history URL, and the map is never rebuilt. Install `@studiometa/js-toolkit@next`, `@studiometa/ui@next`, `@studiometa/ui-mapbox@next`, `mapbox-gl` and `@mapbox/mapbox-gl-geocoder`. Without JavaScript the archive is a searchable and filterable list ([#354])
- The demo has a venue locator at `/venues/`, on `@studiometa/js-toolkit@next` and `@studiometa/ui@next` ([#354])

### Fixed

- The runtime image and the ddev configurations of the starter and the demo build WP-CLI on PHP 8.5 again. The `composer:2` image moved to PHP 8.6 without `mbstring`, and the build failed. A project made from the starter can copy the new `.ddev/web-build/prepend.Dockerfile.wp-cli`. ([#362])
- A section request answers the error status that its template controller, or a `template_redirect` hook, set, as the full page does. It answered `200` before ([#353])
- A `#[AsTimberModel]` class wins over the class of an `#[AsPostType]` with the same name, whatever the order of discovery. Before, the post type class always won, because post types apply after Timber models ([#353])
- `Facets` counts a `category` or `post_tag` facet with its own filter lifted: WordPress keeps the selected category in `cat` (and a tag in `tag_id`), which left every other category of the facet at 0 ([#355])

[#347]: https://github.com/studiometa/foehn-framework/pull/347
[#348]: https://github.com/studiometa/foehn-framework/pull/348
[#349]: https://github.com/studiometa/foehn-framework/pull/349
[#350]: https://github.com/studiometa/foehn-framework/pull/350
[#351]: https://github.com/studiometa/foehn-framework/pull/351
[#352]: https://github.com/studiometa/foehn-framework/pull/352
[#353]: https://github.com/studiometa/foehn-framework/pull/353
[#354]: https://github.com/studiometa/foehn-framework/pull/354
[#355]: https://github.com/studiometa/foehn-framework/pull/355
[#362]: https://github.com/studiometa/foehn-framework/pull/362

## 0.11.4 - 2026-11-18

### Dependencies

- Update dependency oxfmt to v0.78.0 ([#325])

[#325]: https://github.com/studiometa/foehn-framework/pull/325

## 0.11.3 - 2026-11-18

### Added

- The `Hooks\Cleanup\DisableStyleStatesEditing` hook turns off the responsive and state style editing of WordPress 7.1 in the block editor: it sets the `responsiveEditingEnabled` and `blockStatesEditingEnabled` editor settings to `false`. Editors can no longer set block styles per viewport or per state (`:hover`, `:focus`), in the block inspector or in Global Styles. Styles that are already saved still render. Add it to the `hooks` of `foehn.config.php` to use it ([#321])

[#321]: https://github.com/studiometa/foehn-framework/pull/321

## 0.11.2 - 2026-11-18

### Dependencies

- The starter pins its devDependencies to exact versions, so a new project builds its assets with the tool versions this release was tested with ([#229])

[#229]: https://github.com/studiometa/foehn-framework/pull/229

## 0.11.1 - 2026-11-17

### Added

- Each SVG file in the theme's `assets/icons/` is registered with the WordPress 7.1 Icons API, as `<theme directory>/<file name>`. The `icon()` Twig function prints a registered icon with `wp_get_icon()`, and a name without a collection is an icon of the theme: `{{ icon('arrow-right', { size: 16 }) }}`. Before WordPress 7.1, no icon is registered and `icon()` prints nothing ([#318])
- The starter's pagination shows the `arrow-left` and `arrow-right` icons of its `assets/icons/` ([#318])

### Fixed

- The block supports of a Føhn block now reach the front end: the alignment, the colors, the spacing, the typography, the border, the anchor and the custom class render on the first tag of the template, as they do in the editor. A template that prints these attributes itself now gets them twice: remove them from the template. ([#316])
- `ImageCacheHooks` now also clears the transformer cache of the full-size original image (`original_image`) when an attachment is updated or deleted. A large image is scaled to `-scaled`, and with the client-side media processing of WordPress 7.1 a transform asked for before that swap was cached under the original path and was never cleared. ([#317])
- The block supports of an ACF block now reach the front end: the alignment, the colors, the spacing, the typography, the border, the anchor and the custom class render on the first tag of the template, as they do in the editor preview. A template that calls `get_block_wrapper_attributes()` or prints these styles itself now gets them twice: remove them from the template. ([#320])

[#316]: https://github.com/studiometa/foehn-framework/pull/316
[#317]: https://github.com/studiometa/foehn-framework/pull/317
[#318]: https://github.com/studiometa/foehn-framework/pull/318
[#320]: https://github.com/studiometa/foehn-framework/pull/320

## 0.11.0 - 2026-11-17

### Added

- `breadcrumbs()`, a Twig function and a PHP helper (`Studiometa\Foehn\breadcrumbs()`), gives the breadcrumb trail of the current request as a list of `{label, url}` items, so the theme writes its own markup. The current page, the last item, has no URL. The items come from Rank Math. The list is empty when Rank Math or its breadcrumbs are off ([#305])
- `Hooks\Security\DisableAuthorSitemap`, an opt-in hook, removes the author sitemaps, which list user slugs: the core one (`/wp-sitemap-users-1.xml`) and the one of Rank Math (`/author-sitemap.xml`, which then answers 404, also from the cache of Rank Math). Add it to `hooks` in `foehn.config.php`. The starter names it in its list of opt-in hooks ([#307])
- With the redirections module of Rank Math on, a redirection that is created, changed or turned on purges the stored page of its source. A source that is a pattern (contains, starts with, ends with, regex, or exact that ignores case) empties the whole page cache. Before, a page stored before the redirection hid it ([#303])
- A new docs page, Rank Math, lists what Føhn does when Rank Math is active ([#303])
- `#[AsCustomizerSection]` adds a section to the Customizer with a native control for each setting it declares, stored as an option and read with `Settings::get()`. The id of a section that exists, such as `title_tagline`, adds the fields to that section ([#313])
- `wp foehn inspect settings` gives the admin screen of each settings page and Customizer section ([#313])
- The installer writes a `wp-content/maintenance.php` drop-in. During maintenance it sends a `503` with `Retry-After` and prints the theme's `maintenance.php`, or a plain page when the theme has none ([#315])

### Changed

- Without `PageCacheConfig::$warmSitemap`, the page cache warm-up reads the sitemap index of Rank Math when its sitemap module is on. Before, it read the core sitemap, which Rank Math turns off, and warmed only the home page. A project that set `warmSitemap: '/sitemap_index.xml'` for Rank Math can remove it ([#303])
- **Breaking:** `CleanImageSizes` keeps `thumbnail` as the only core image size WordPress writes on upload. It also removes `medium` and `large`, so a theme that prints these sizes without an image transformer gets the full image. The sizes a theme adds stay ([#314])
- **Breaking:** `SettingsPageInterface` is renamed `SettingsInterface`, because a Customizer section implements it too. Rename it in each settings page class ([#313])
- **Breaking:** `#[AsSettingsPage]` draws its form with `add_settings_field()`, a native field for each setting, so the page looks like the WordPress settings screens. The `template` argument and `SettingsFormInterface` are removed: give each `Setting` a `label`, a `description` and a control instead, and delete the Twig form ([#312])
- `Setting::string()` takes `control` (`text`, `textarea`, `email`, `url` or `tel`), and `Setting::string()` and `Setting::int()` take `options` for a `<select>`. Every factory takes `label`. The control sets the default sanitizer, and a select keeps one of its options ([#312])
- `wp foehn inspect settings` gives the label and the control of each setting ([#312])

### Removed

- The starter no longer ships `CLAUDE.md`. It only imported `AGENTS.md`, and Claude Code now reads `AGENTS.md` itself. A project created from an earlier starter can delete its `CLAUDE.md` when it holds only `@AGENTS.md` ([#298])

### Fixed

- A container template that prints `content` twice mounts its inner blocks once in the editor, at the first place, and the editor warns in the console. It mounted two `InnerBlocks` in one block, which WordPress does not support. ([#301])
- A discovery cache that names a deleted class no longer stops WordPress from booting. Føhn empties the cache and discovers again. Before, every request and every WP-CLI command, `wp foehn discovery:clear` too, failed with a `ReflectionException`, and the cache folder had to be deleted by hand ([#309])
- A full flush of the page cache (`wp foehn cache:clear`, the dashboard, the admin bar) no longer queues the sitemap warm-up in an environment that `PageCacheConfig::$environments` does not list. Before, with `warmAfterPurge` on, it queued `WarmSitemap` jobs where the cache is off ([#308])
- `wp foehn verify --output=<path>` resolves a relative path from the directory where the command runs. Before, it resolved it from `ABSPATH`, often `web/wp`, so `mkdir -p build && wp foehn verify --output=build/report.json` did not write the report in that `build` directory. A CI job that read the report under `ABSPATH` must read it from the working directory, or give an absolute path ([#310])
- A change to a setting that a `#[AsSettingsPage]` declares empties the page cache, as a change to the site title does. The pages kept the old value until their TTL expired ([#312])

[#298]: https://github.com/studiometa/foehn-framework/pull/298
[#301]: https://github.com/studiometa/foehn-framework/pull/301
[#303]: https://github.com/studiometa/foehn-framework/pull/303
[#305]: https://github.com/studiometa/foehn-framework/pull/305
[#307]: https://github.com/studiometa/foehn-framework/pull/307
[#308]: https://github.com/studiometa/foehn-framework/pull/308
[#309]: https://github.com/studiometa/foehn-framework/pull/309
[#310]: https://github.com/studiometa/foehn-framework/pull/310
[#312]: https://github.com/studiometa/foehn-framework/pull/312
[#313]: https://github.com/studiometa/foehn-framework/pull/313
[#314]: https://github.com/studiometa/foehn-framework/pull/314
[#315]: https://github.com/studiometa/foehn-framework/pull/315

## 0.10.2 - 2026-11-16

### Added

- The block editor draws a Føhn block from its own Twig template and makes it editable in place: the template's root element is the block element, the inner blocks of a container mount where the template prints `content`, and an element marked with `{{ block_editable('<attribute>') }}` is edited on the canvas. `is_block_editor()` tells a template it renders for the editor. ([#297])
- A `richtext` control for a string attribute that keeps bold, italic and links as HTML, and a `placeholder` key for an empty in-place field. ([#297])
- An `image` attribute gets a replace button in the block toolbar. ([#297])
- The starter and the demo load the theme stylesheet and script in the block editor, on `enqueue_block_assets`, so blocks with js-toolkit components work on the canvas too. ([#297])

### Changed

- The editor no longer shows a container's inner blocks without its template, and no longer shows a non-container block as an inert `ServerSideRender` preview. To keep editing a string attribute in the sidebar, do not mark it with `block_editable()`. ([#297])
- The editor script depends on `wp-api-fetch` and `wp-data` instead of `wp-server-side-render`. ([#297])

[#297]: https://github.com/studiometa/foehn-framework/pull/297

## 0.10.1 - 2026-11-16

### Fixed

- `@studiometa/foehn-vite-plugin` sets `publicDir: false`. Vite took the `public/` directory of the project, which `studiometa/foehn-installer` copies to the document root, as its own public directory: it copied its files (`.user.ini`, `wordfence-waf.php`, `robots.txt`…) into the theme build, and its dev server served them. A project that sets `publicDir` keeps its value. Delete the copied files from the theme build directory, or build again from a clean directory ([#296])

[#296]: https://github.com/studiometa/foehn-framework/pull/296

## 0.10.0 - 2026-11-16

### Added

- `PageCacheConfig::$warmSitemap` accepts a path on the site, such as `'/sitemap_index.xml'`. Føhn reads it from `home_url()`, so one configuration works on every host. A full URL is still read as it is ([#280])
- `wp foehn verify --profile=production` has a `page-cache-snippet` check. It fails when an nginx page cache snippet of the project carries the policy hash of another config or of an older release. A deploy that runs the production profile now fails until the snippet is generated again with `wp foehn cache:config --server=nginx` ([#282])
- The `foehn/template_controller/skip` filter skips the template controllers for one request: return `true` and WordPress includes the template file that it chose. It receives `false`, the template name and the class name of the controller. Use it in place of removing `TemplateControllerDiscovery::handleTemplateInclude` from `template_include` ([#285])
- `wp foehn db:export` has three more presets. **WPML**: the translation links, the languages and the string translations keep their rows, so a multilingual site still works after import. Before, these `icl_*` tables had no rule and were exported empty. Translation jobs, batches and queues are structure only. **Rank Math**: redirections and internal links keep their rows; the 404 log and the analytics are structure only. **Action Scheduler** without WooCommerce: `actionscheduler_*` is structure only, as with WooCommerce, because the arguments and the logs of an action can hold personal data ([#293])
- `FOEHN_TRUST_FORWARDED_PROTO=true` in the environment makes the generated `wp-config.php` set `$_SERVER['HTTPS']` to `on` when the `X-Forwarded-Proto` header says `https`. Use it on a host behind a load balancer or a CDN that terminates TLS, where `is_ssl()` was false and WordPress wrote `http://` URLs. Off by default: turn it on only when every request comes through the proxy and the proxy replaces the header. Run `composer install` to generate `wp-config.php` again ([#294])

### Changed

- The test bootstrap of the starter loads `tests/php/stubs.php`, the stubs of the project, before `vendor/studiometa/foehn/tests/wp-stubs.php`. Each WordPress function in the Føhn stubs is defined only when it does not exist yet, so a stub of the project now wins, also after a Føhn release adds a stub with the same name. A project created from an earlier starter must load its own stubs before the Føhn file in `tests/php/bootstrap.php`. See [Unit tests](https://studiometa.github.io/foehn-framework/guide/starter-theme#unit-tests) ([#279])
- **Breaking:** the constructor of `Studiometa\Foehn\PageCache\Invalidator` takes a third argument, the `JobDispatcher`. Code that builds an `Invalidator` itself must pass it; code that gets it from the container changes nothing ([#280])
- **Breaking:** `TemplateNames::single()` and `TemplateNames::page()` take a third argument, the page template of the post (`get_page_template_slug()`), or `null` ([#284])
- **Breaking:** a `template_include` callback with a priority higher than 5 now receives the path of the Føhn template file, not an empty string, for a request that a template controller handles. A callback that returns another file replaces the controller. To keep a request away from the controllers, use the `foehn/template_controller/skip` filter ([#286])

### Fixed

- A hit from the page cache drop-in no longer sends the `responseHeaders`. The web server already adds its server-level headers to this PHP response, as to a page that PHP renders, so nginx sent each of these headers twice (for example `X-Frame-Options`). nginx hits still send them. An invalid `responseHeaders` value no longer stops the drop-in from serving hits: only `wp foehn cache:config` refuses it ([#281])
- With `warmAfterPurge` on, every full flush of the page cache now queues the warm-up of the sitemap: `wp foehn cache:clear` and the **Clear** button of the Føhn dashboard and of the admin bar too, not only a flush that a WordPress event started. A deploy that runs `wp foehn cache:clear` now warms the site again ([#280])
- `wp foehn cache:status` finds each nginx page cache snippet in `config/nginx/` and `.ddev/nginx/` by the comment that the generator writes, whatever its file name. Before, it read only `foehn-page-cache.conf`, so a snippet committed under another name went stale after an upgrade without a warning ([#282])
- Template controllers no longer render an oEmbed request (`/my-post/embed/`, `is_embed()`). WordPress renders its embed template, so another site that embeds a link to a post shows the embed card, not the full page of the theme ([#283])
- Template controllers take the page template that a page or a post selects (`_wp_page_template`) into account. Its file name without `.php`, such as `page-wide` for `page-wide.php`, is the first template name of the request, before `page-{slug}`, `page-{id}` and `page`, as in the WordPress hierarchy. A controller can claim it with `#[AsTemplateController('page-wide')]`. A controller that claims `page-*` now also gets the page templates whose file starts with `page-` ([#284])
- Context providers now run for a view that a template renders with Timber directly, such as `Timber::render('components/footer.twig', Timber::context())` in a `footer.php` that a plugin loads. The view name is the file name without `.twig`. Before, they ran only for a view rendered with `ViewEngine::render()`, so `current_year` and the other values of a `*` provider were missing. A plugin that renders its own Twig files with Timber now gets the `*` providers too ([#287])
- A page that a template controller renders now goes through the template enhancement output buffer of WordPress 6.9 and later. Føhn printed the page inside the `template_include` filter and returned an empty string, so `wp_before_include_template` never fired, the buffer never started, and the styles of the blocks printed late (`wp-block-*-inline-css`, `core-block-supports-inline-css`) stayed at the end of the body. `template_include` now returns the path of a Føhn template file, `resources/templates/template-controller.php`, and WordPress includes it: that file runs the controller ([#286])
- Outside production, a page now carries `noindex, nofollow` in its robots meta tag when Rank Math is active. Rank Math removes every `wp_robots` filter and printed `index, follow`, so a staging page was indexable from its HTML (the `X-Robots-Tag` header still said `noindex`). Føhn now also filters `rank_math/frontend/robots`. Yoast SEO needed no change ([#288])
- `@studiometa/foehn-vite-plugin` sets Vite's `base` to `'./'` in a build. With the default `base: '/'`, the chunks of a dynamic `import()` and their `modulepreload` hints pointed at the site root and answered 404, because WordPress serves the build from the theme. A project that set `base: command === 'build' ? './' : '/'` by hand can remove it. A `base` set in `vite.config.js` still wins ([#295])

[#279]: https://github.com/studiometa/foehn-framework/pull/279
[#280]: https://github.com/studiometa/foehn-framework/pull/280
[#281]: https://github.com/studiometa/foehn-framework/pull/281
[#282]: https://github.com/studiometa/foehn-framework/pull/282
[#283]: https://github.com/studiometa/foehn-framework/pull/283
[#284]: https://github.com/studiometa/foehn-framework/pull/284
[#285]: https://github.com/studiometa/foehn-framework/pull/285
[#286]: https://github.com/studiometa/foehn-framework/pull/286
[#287]: https://github.com/studiometa/foehn-framework/pull/287
[#288]: https://github.com/studiometa/foehn-framework/pull/288
[#293]: https://github.com/studiometa/foehn-framework/pull/293
[#294]: https://github.com/studiometa/foehn-framework/pull/294
[#295]: https://github.com/studiometa/foehn-framework/pull/295

## 0.9.0 - 2026-11-16

### Added

- `CacheInterface` extends `Psr\SimpleCache\CacheInterface` (PSR-16), so any library that takes a PSR-16 cache can use Føhn's cache. `studiometa/foehn` now requires `psr/simple-cache` `^3` ([#265])
- `CacheInterface::clear()`, `getMultiple()`, `setMultiple()` and `deleteMultiple()`. `clear()` removes only the entries of Føhn's cache, also with a persistent object cache ([#265])
- `TaggedCache` implements PSR-16 too: `get()`, `has()`, `clear()` (flushes its tags) and the `*Multiple()` methods ([#265])
- An invalid key (empty, or with one of `{}()/\@:`) throws `Studiometa\Foehn\Cache\InvalidArgumentException`, which implements `Psr\SimpleCache\InvalidArgumentException` ([#265])

### Changed

- **Breaking:** a TTL of `0` or less deletes the entry, as PSR-16 requires. It no longer stores the value with no expiration. Pass `null` (or no TTL) to `set()` and `remember()` to store a value with no expiration ([#265])
- **Breaking:** `CacheInterface::set()` and `remember()` take `null|int|\DateInterval` as TTL, and the TTL of `set()` defaults to `null`. A class that implements `CacheInterface` must implement the PSR-16 methods and these signatures ([#265])
- **Breaking:** `TaggedCache::put()` is renamed `set()`. Replace `$cache->tags([...])->put(...)` with `$cache->tags([...])->set(...)` ([#265])
- **Breaking:** `TransientCache` names its transients `<prefix><version>_<key>`, and stores each value wrapped in an array, so that `false` and `null` are read back as they were stored. Entries written by an earlier release are not read anymore: they expire, or `wp transient delete --all` removes them ([#265])
- `flushTag()` and `flushTags()` count the entries that were in the cache. A key whose entry had already expired is not counted ([#265])
- Each `TransientCache` prefix keeps its tag mapping in its own `<prefix>cache_tags` option. The default prefix still uses `foehn_cache_tags` ([#265])

### Removed

- **Breaking:** `CacheInterface::forget()` and `TaggedCache::forget()` are removed. Use `delete()` ([#265])
- **Breaking:** `CacheInterface::forever()`, `rememberForever()` and the same methods of `TaggedCache` are removed. Use `set($key, $value)` and `remember($key, null, $callback)` ([#265])
- **Breaking:** the `Studiometa\Foehn\config()` helper and `Kernel::getConfig()` are removed. They only read the legacy `Kernel::boot($path, [...])` array. Read a setting from its typed config class instead: inject it in a constructor, or call `app(TimberConfig::class)` (or `FoehnConfig`, `PageCacheConfig`, …) ([#265])

### Fixed

- `render()` and `renderFirst()` of the view engine no longer stop with a `TypeError` when an array context holds a `post`, `posts`, `site` or `user` value of another type, such as the `user => false` Timber gives to an anonymous visitor: such a value is now dropped, as in template controllers. ([#263])
- `wp help foehn cache:clear` now gives a deploy line that works: `wp foehn cache:config --server=nginx --write`. `cache:config` stops without `--server`. ([#263])
- The docblock of `FoehnConfig::$debug` now says it defaults to `false`; only `FoehnConfig::fromArray()` falls back to `WP_DEBUG`. ([#263])
- The docblock of `QueryFiltersHook` now enables it in the `hooks` list of `app/foehn.config.php`, not with the old `Kernel::boot()` array. ([#263])

[#263]: https://github.com/studiometa/foehn-framework/pull/263
[#265]: https://github.com/studiometa/foehn-framework/pull/265

## 0.8.2 - 2026-11-16

### Dependencies

- Update docs devDependencies ([#231])
- Update rustfs/rustfs Docker tag to v1.0.5 ([#246])
- Update symplify/monorepo-split-github-action action to v2.4.5 ([#247])
- Update devDependencies ([#255])
- Update weareikko/code-review action to v0.11.1 ([#256])

[#231]: https://github.com/studiometa/foehn-framework/pull/231
[#246]: https://github.com/studiometa/foehn-framework/pull/246
[#247]: https://github.com/studiometa/foehn-framework/pull/247
[#255]: https://github.com/studiometa/foehn-framework/pull/255
[#256]: https://github.com/studiometa/foehn-framework/pull/256

## 0.8.1 - 2026-11-13

### Added

- `studiometa/foehn-installer` copies the content of the project `public/` directory into the generated web root on `composer install`, dotfiles included. Put the files that must be at the document root (`.user.ini`, `robots.txt`, `favicon.ico`, `.well-known/`) there. `extra.foehn.public-dir` sets another directory. The installer does not copy to `index.php`, `wp-config.php`, the WordPress directory or `wp-content/`, and the next install removes a file deleted from `public/`. A Docker build must copy `public/` before `composer install`. ([#257])
- `wp foehn verify --profile=production` has a `public-files` check: it fails when a file of the public directory is missing from the web root or is different there. ([#257])
- The starter has an empty `public/` directory. ([#257])
- `PageCacheConfig::$storage`: with `PageCacheStorage::Bucket`, the page cache stores pages in the `humanmade/s3-uploads` bucket under `cache/pages/`, and the nginx snippet from `wp foehn cache:config --server=nginx` serves hits from the bucket. All instances of a site then read and purge one cache. Use it only on a site with more than one instance: hits are slower, only nginx serves them, the bucket must allow anonymous reads, and each deploy must run `wp foehn cache:clear`. ([#258])
- The starter has a seeder, `App\Seeders\MenusSeeder`: `wp foehn seed` creates the header, footer and legal menus with a Home link when they are missing, and assigns them to their locations. A second run creates nothing. ([#260])
- The demo shows more of Føhn on its pages: an interactive block on the Interactivity API, blocks with the `gallery`, `posts` and `file` controls and with `parent`, a block pattern, the hero, section and callout blocks and the reading-time binding in seeded content, a journal with categories, tags and a password-protected post, project tags, a film embedded with `video_embed()`, `ContentImageHooks`, testimonial meta, `Model::query()` in a controller, a `#[AsTimberModel]` for attachments, a `#[AsTwigExtension]`, the twig-toolkit helpers, the query helpers, a `#[AsShortcode]`, `#[AsRestRoute]` routes, a tagged cache, an `#[AsAcfFieldGroup]` and the `AGENTS.md` block of `wp foehn agents-md`. ([#261])
- The demo runs Action Scheduler. Saving a project dispatches a `#[AsJob]` that requests the image transforms of its plates, so the first visitor does not wait for them. ([#261])
- The demo schedules two `#[AsCron]` jobs: one on a daily interval that warms the plates of every project, and one on the cron expression `0 0 1 1 *` that empties the page cache at midnight on 1 January. Its seeded site timezone is Europe/Paris, so the expression runs at midnight in Paris. ([#261])
- The demo has two commands of its own under `wp app`: `projects:stats`, which only reads, and `projects:reorder`, which declares `writes: true` and so runs in production only with `--dry-run` or `--force`. ([#261])
- The demo turns on `SecurityHeaders`, `DisableFileEditor`, `RestApiAuth` and `CleanContent`. ([#261])
- The demo has a `foehn.local.config.php` that starts from `foehn.config.php` and turns on `debug`, `recordErrors` and `traceRequests`, and its footer prints the environment from `Env::get()`. ([#261])
- The demo's page cache sets `cacheControl`, repeats the `SecurityHeaders` headers in `responseHeaders`, and warms the pages a purge removes with `warmAfterPurge` and `warmExclude`. `examples/page-cache.production.config.php` shows bucket storage, and the bucket smoke test runs that file and checks that editing a project purges its page. ([#261])
- The demo has a `public/` directory with `robots.txt`, `favicon.ico` and `.well-known/security.txt`. Its Docker image copies it before `composer install` and into the final stage, so `wp foehn verify --profile=production` passes its `public-files` check. Its ddev nginx serves `/.well-known/`. ([#261])
- The demo has a `db-export.config.php`, and its database dump is made with `wp foehn db:export`. `database/restore.sh` sets the admin password after the import, since an export keeps no password hash. ([#261])

### Changed

- The starter `AGENTS.md` lists `composer test:smoke` in its checks, and tells a coding agent to put the files of the document root in `public/`. ([#260])
- The starter guide has a release checklist for production: `WP_ENVIRONMENT_TYPE=production`, `composer install --no-dev`, `npm run build`, `wp foehn cache:config --server=nginx --write`, `wp foehn cache:clear` (necessary with bucket storage), a real cron and `wp foehn verify --profile=production`. It also lists every place of the theme name to change when you rename the theme. ([#260])
- The starter `.env.example` sets `DISABLE_WP_CRON=false`, so WordPress cron, `#[AsCron]`, `#[AsJob]` and the page-cache warm-up run in a new local project. Production keeps the default (`true`) and a real cron. Add the line to the `.env` of a local project created from an earlier starter. ([#260])
- The starter `theme/app/page-cache.config.php` names the page cache options a project may need, with links to the guide: `browserMaxAge`, `cacheControl`, `responseHeaders`, `warmAfterPurge`, `warmSitemap`, `warmExclude` and bucket `storage`. The active values do not change. ([#260])
- The starter enables `DisableFileEditor` in `theme/app/foehn.config.php`: the admin has no theme or plugin file editor. A comment names `SecurityHeaders` and `RestApiAuth`, which stay opt-in. ([#260])
- The starter no longer ships the framework smoke suites in `tests/smoke/`: a created project keeps `tests/smoke/run.sh` and a short Pest test, `SiteTest.php`, that `composer test:smoke` runs against the started ddev site (home page with no PHP error, active theme). The starter `composer.json` no longer has the `Studiometa\Foehn\Smoke\` autoload. A project created from an earlier starter can delete the other files in `tests/smoke/` and that autoload entry. ([#260])
- The demo requires `studiometa/foehn-acf` and the free ACF plugin. Its projects have a `#[AsAcfFieldGroup]` with the `ButtonLinkBuilder` fragment, and the release moves and checks the demo's `studiometa/foehn-acf` pin with the other ones. ([#261])
- The demo's series archives are at `/series/<slug>/` and its project tag archives at `/project-tags/<slug>/`. `/projects/series/<slug>/` was a 404. ([#261])
- After a deploy to Fly, the demo's workflow runs one pass of the real cron, warms the page cache with `wp foehn cache:warm --sync` and runs `wp foehn verify --profile=production`, which fails the job on a failed check. ([#261])
- The demo's README and its guide page list every feature the demo shows in the same table, and have the same "Try the CLI" and "Debugging" sections, with the admin cache controls. ([#261])

### Fixed

- In a project created from the starter, `ddev start` now installs WordPress (`admin` / `admin`) and activates the theme when WordPress is not installed, and runs `composer install` when `vendor/` is missing, as the documentation says. The hook is in `.ddev/config.yaml`. A project created from an earlier starter can copy the `hooks:` block of the starter `.ddev/config.yaml`. ([#260])
- The `wp_interactive`, `wp_context`, `wp_directive`, `wp_bind`, `wp_on`, `wp_class` and `wp_text` Twig functions and the `video_embed`, `video_id`, `video_platform` and `video_is_supported` functions and filters are registered. Their extensions had no `#[AsTwigExtension]`, so a template that used them failed with "Unknown function". ([#261])
- `Model::query()->get()` and `Model::all()` return a list of posts. They returned Timber's collection object, so PHP threw a `TypeError` on the `array` return type at every call. ([#261])
- `wp_context()` and the `wp_context` filter encode `<`, `>` and `&` like WordPress does. A `>` in a value made `wptexturize` rewrite the rest of a block rendered in post content, and the block broke. ([#261])
- The view script of a block with `interactivity: true` depends on `@wordpress/interactivity`, so WordPress puts that module in the import map. Before, `import { store } from '@wordpress/interactivity'` failed on a page with no core interactive block. ([#261])
- The Twig extensions guide and the `foehn` skill name the twig-toolkit tag `{% html_element %}` … `{% end_html_element %}`. They said `{% element %}`, which Twig does not know. ([#261])
- A command with `writes: true` that does not run in production names itself as WP-CLI registers it: `` `wp app import:products` `` for a project command and `` `wp foehn-acf make:acf-block` `` for a command of foehn-acf. It said `wp foehn <name>` for each command. ([#261])
- The demo's footer links to a Legal page that exists, its banner and page-size settings change the site, and it removes the inline global styles like the starter. ([#261])

[#257]: https://github.com/studiometa/foehn-framework/pull/257
[#258]: https://github.com/studiometa/foehn-framework/pull/258
[#260]: https://github.com/studiometa/foehn-framework/pull/260
[#261]: https://github.com/studiometa/foehn-framework/pull/261

## 0.8.0 - 2026-11-12

### Added

- `wp foehn inspect` reports the project model from what discovery found: post types with their Timber model, `#[AsPostMeta]` fields and taxonomies, taxonomies, blocks, patterns, block bindings, template controllers, context providers, menus, image sizes, rewrite rules, REST routes, `wp foehn` commands, active plugins with their versions, theme supports and the Vite entry points. With no section it prints a summary, the names in each section; `wp foehn inspect <section>...` prints the named sections in full, `--all` prints every section, and `--format=json` gives the report on one line to a program or a coding agent. See [Project Inspection](https://studiometa.github.io/foehn-framework/guide/cli-commands#project-inspection) ([#218])
- `ViteManifest::entries()` lists the entry points of the build, and `ViteManifest::devServer()` gives the dev server URL while `npm run dev` runs ([#218])
- Every `make:*` command, the `foehn-acf` ones included, takes `--format=json`. It prints the files with their status (`created`, `overwritten`, `exists`, `would-create`, `would-overwrite`) and the next steps. With `--dry-run`, it also prints the contents that would be written. See [Scripts and Coding Agents](https://studiometa.github.io/foehn-framework/guide/cli-commands#scripts-and-coding-agents) ([#220])
- `ClassFileGenerator::plan()` tells what `ClassFileGenerator::write()` would do, without touching the disk ([#220])
- A `make:*` command puts its class next to the classes of the same kind the project declares: in their directory, in their namespace and under the parent class most of them extend. With none, it uses its default directory. See [Where a Generated Class Goes](https://studiometa.github.io/foehn-framework/guide/cli-commands#where-a-generated-class-goes) ([#220])
- `make:post-type` takes `--meta=<key>[:<type>],…`, which declares each field with `#[AsPostMeta]` and writes a typed accessor for it, and `--rewrite-slug=<slug>` ([#220])
- The `make:post-type` and `make:model --post-type` notes name the Twig files to create where the theme keeps its views of the same kind (`templates/pages/single-<name>.twig` in the starter), and the controller that renders each one ([#220])
- `wp foehn inspect settings` lists each `#[AsSettingsPage]` with the options it stores: option name, type, default and sanitizer. The sanitizer runs under WP-CLI too, so `wp option update` saves a value as the admin form does ([#219])
- The `blocks` section of `wp foehn inspect` gives each block attribute with its type, default and allowed values ([#219])
- The `templates` section of `wp foehn inspect` gives, for each WordPress template a controller claims, the controller that renders it and the ones it overrides. A new `views` section gives, for each Twig file of the theme, the context providers that match it in the order they run. Both list the context keys known without rendering: the keys Føhn and Timber always set, and the keys a controller or provider sets with a literal `with()` call. See [Template context](https://studiometa.github.io/foehn-framework/guide/cli-commands#template-context) ([#219])
- `wp foehn skill` lists the Agent Skills of the installed packages, with their package and installed version, and prints one `SKILL.md` (`wp foehn skill foehn`) or one reference file (`--reference=<file>`, `--list-references`). It reads every Composer package with a `skills/<name>/SKILL.md`, third-party packages included, and `node_modules/@studiometa/foehn-vite-plugin/skills`. See [Agent Skills](https://studiometa.github.io/foehn-framework/guide/cli-commands#agent-skills) ([#221])
- The starter ships an `AGENTS.md`, and a `CLAUDE.md` that imports it. It tells a coding agent to read the installed skills, run `wp foehn inspect` and preview `make:*` commands with `--dry-run --format=json` before it writes code. A project made from an earlier starter can copy it from `packages/starter/AGENTS.md` ([#221])
- The `foehn` skill starts with the steps to follow before writing code: `wp foehn inspect`, then `make:*` with `--dry-run`, then `wp foehn discovery:clear` ([#221])
- `wp foehn db:export [<file>|-] [--from=<date>]` writes a light, anonymized, gzipped dump of the database, to import on a local copy of the site. Users, user meta, comments and WooCommerce orders are anonymized, transients and old revisions are left out, and a table that no rule covers is exported without rows and listed in a warning. A project declares its own tables in `app/db-export.config.php` with `DatabaseExportConfig`. See [Database Export](https://studiometa.github.io/foehn-framework/guide/database-export) ([#227])
- Seeders: a class with `#[AsSeeder(order:, description:)]` that implements `SeederInterface` writes the sample content of a site in `run()`. `wp foehn seed` runs every seeder by `order` (then by class name), `--class=<name>` runs one, and `--dry-run` lists them. The command stops with exit status 1 at the first seeder that throws. A seeder must be idempotent. See [Seeders](https://studiometa.github.io/foehn-framework/guide/seeders) ([#226])
- `Upsert::post($type, $slug, $data, $meta)` updates the post of this type that has this slug, or creates it, so a seeder can run again without duplicating content ([#226])
- `wp foehn make:seeder <name>` generates a seeder in `app/Seeders/`, with `--order`, `--description`, `--dry-run` and `--format=json` ([#226])
- `wp foehn inspect` has a `seeders` section with the class, order and description of each seeder, in run order ([#226])
- The starter `AGENTS.md` tells coding agents to put sample content and menus in a seeder and run `wp foehn seed`, never to create them only in the database. A project made from an earlier starter can copy the section from `packages/starter/AGENTS.md` ([#226])
- `wp foehn inspect` starts its summary with a `problems` section, and `wp foehn inspect problems` gives the `class`, `attribute`, `reason` and `fix` of each one: the classes discovery skipped, and a post type or taxonomy that names a taxonomy or post type no attribute declares and WordPress does not register. See [Problems and Errors](https://studiometa.github.io/foehn-framework/guide/troubleshooting) ([#237])
- `wp foehn discovery:status` lists the classes discovery skipped, with the reason and the fix ([#237])
- `wp foehn errors` prints the last errors of the site in a few lines: uncaught exceptions, fatal errors, and the warnings and notices of the theme's own code, with the file and line, the Twig template and line, a short stack of the theme's frames, the URL, the WordPress template, the controller, the view and its context keys. `--limit`, `--level`, `--since`, `--format=json` and `--clear` filter and empty the log. See [The error log](https://studiometa.github.io/foehn-framework/guide/troubleshooting#the-error-log) ([#238])
- Errors are recorded in the `local` and `development` environments, to `wp-content/cache/foehn/errors/errors.jsonl` (3 files of 256 KB at most). `FoehnConfig::$recordErrors` (`'record_errors'` in the array config) turns recording on in another environment, or off ([#238])
- `wp foehn trace [<path>|<id>|last|list]` prints what a front-end request ran: the status, time and query count, the template files WordPress tried and the one it found, the template controller, each Twig view with the views `renderFirst()` tried, its context providers and its context keys, the blocks, and the errors of the request. With a path, the command requests the page on the site; `--format=json` prints every field. ([#239])
- In the `local` and `development` environments, each front-end request sends its id in the `X-Foehn-Trace` response header and stores its trace in `wp-content/cache/foehn/traces` (the last 100). `FoehnConfig::$traceRequests` (`trace_requests`) turns tracing on or off in any environment. ([#239])
- `wp foehn errors --request=<id>` prints only the errors of one traced request. An error entry now carries the id of its request in `requestId`. ([#239])
- `@studiometa/foehn-vite-plugin` turns on Vite 8's `server.forwardConsole` in dev, unless `vite.config.js` sets it: the page sends its console errors and warnings, uncaught errors and unhandled promise rejections to the dev server. The plugin also writes them to `browser-errors.jsonl` in `outDir` (`theme/dist/` in the starter), with the source file and line mapped through the source map, in at most 3 files of 256 KB. Set `server.forwardConsole: false` to turn it off. Vite 6 and 7 send nothing. ([#241])
- `wp foehn errors --browser` prints the entries of that browser log, with the `--limit`, `--level=error,rejection,console`, `--since`, `--format=json` and `--clear` options. ([#241])
- `wp foehn log` reads the WordPress debug log (`wp-content/debug.log`, or the path `WP_DEBUG_LOG` holds) as entries: level, message, file and line, and the stack trace of a fatal error. Entries that repeat are one group with a count and the time of the first and the last. It prints the last 20 groups; `--level`, `--since`, `--grep`, `--limit` and `--format=json` select and format them. When `WP_DEBUG_LOG` is off, it says how to turn it on: `WP_DEBUG=true` in `.env`. ([#240])
- `#[AsCliCommand(writes: true)]` marks a command that changes content or files. When `wp_get_environment_type()` is `production`, such a command does not run unless `--force` or `--dry-run` is given, and the error says why and how. A project command that sets it must declare `[--force]` in its `longDescription`. See [Production Environment](https://studiometa.github.io/foehn-framework/guide/cli-commands#production-environment) ([#243])
- `wp foehn salts:generate --dry-run` names the file that would get the keys and the keys it would replace, and writes nothing ([#243])
- `wp foehn inspect templates` gives each template a `url` to test it with: the newest published post of its type, the post type archive, the term with the most posts, the front page, the posts page, a search, a missing page, or the author or month of the newest post. A template that no such URL renders has `url: null` and a `noUrl` reason, such as `Its sample URLs render 'single-*' instead.` or, for a pattern like `tax-*`, `Føhn gives no request a template name like this.`. See [Test URLs](https://studiometa.github.io/foehn-framework/guide/cli-commands#test-urls) ([#242])
- `wp foehn agents-md` writes the Føhn block in the project's `AGENTS.md`, between `<!-- foehn:begin -->` and `<!-- foehn:end -->`: the first commands an agent runs (inspect, `make:*` with `--dry-run`, seeders, `errors`, `log`, `trace`) and one line for each installed skill and reference file, with the command that prints it. It changes nothing outside the markers, adds the block at the end of a file without them, creates a missing file, and writes nothing when the block is current. Run it after `composer update` or `npm update` and commit the change. Like the other commands that write, it refuses to run in production without `--force` or `--dry-run`. See [AGENTS.md Block](https://studiometa.github.io/foehn-framework/guide/cli-commands#agents-md-block) ([#244])
- `cliNamespace` in `FoehnConfig` (`'cli_namespace'` in the array config) sets the WP-CLI command the `#[AsCliCommand]` classes of the project go under. The default is `app`. A name with a space, an empty name or `foehn` throws an `InvalidArgumentException`. See [Command Namespace](https://studiometa.github.io/foehn-framework/guide/cli-commands#command-namespace) ([#248])
- A package declares the WP-CLI namespace of its `#[AsCliCommand]` classes with `"extra": {"foehn": {"cli-namespace": "<name>"}}` in its `composer.json`. Without it, the namespace is the package name without its vendor: `acme/shop-tools` gives `wp shop-tools <name>`. A namespace that is not one word of lowercase letters, digits, `-` and `_`, or that is `foehn`, is reported in `wp foehn inspect problems` and the commands of the package are not registered. See [The namespace of a package](https://studiometa.github.io/foehn-framework/guide/cli-commands#the-namespace-of-a-package) ([#248])
- `#[AsCron]` accepts a cron expression with five fields, for example `#[AsCron('0 0 * * *')]` for every day at midnight. The expression runs in the site timezone (`wp_timezone()`), not in UTC as with `as_schedule_cron_action()`. An invalid expression skips the class and records a discovery problem. ([#249])
- `#[AsCron]` schedules a job again when its interval or its expression changed, or when an interval became an expression. Before, a changed schedule kept the old one until somebody removed the pending action by hand. ([#249])
- `PageCacheConfig` takes `cacheControl`, the whole `Cache-Control` value of a page-cache hit. The drop-in sends it and `wp foehn cache:config --server=nginx` writes it, in place of `public, max-age=<browserMaxAge>, must-revalidate`. A site that migrates from WP Rocket can keep `no-cache, no-store, must-revalidate` ([#251])
- `PageCacheConfig` takes `responseHeaders`, static headers that the drop-in and the generated nginx snippet send on every hit. List there the headers your server sets at server level, such as the `X-Frame-Options`, `X-XSS-Protection` and `X-Content-Type-Options` of the Laravel Forge template: the cache location of the nginx snippet has its own `add_header` lines, so nginx drops the server-level ones on a hit. See [The headers of a hit](https://studiometa.github.io/foehn-framework/guide/page-cache#the-headers-of-a-hit) ([#251])
- `wp foehn cache:config` refuses a `cacheControl` or `responseHeaders` value it cannot write safely, for nginx and for Apache, and `wp foehn cache:status` warns about it: the drop-in serves no page while such a value is set ([#251])
- `PageCacheConfig::$warmAfterPurge` queues the warm-up of the pages that a purge removed, through Action Scheduler: one `WarmUrl` job for each purged URL after a content change, and one job that warms every sitemap URL after a full flush. Off by default. ([#250])
- `PageCacheConfig::$warmSitemap` names the sitemap or sitemap index that `wp foehn cache:warm` and the warm-up after a flush read, for example `https://example.com/sitemap_index.xml` on a site where Rank Math or Yoast turn the core sitemap off. ([#250])
- `PageCacheConfig::$warmExclude` lists regular expressions, matched anywhere in the full URL, of URLs that are never warmed. ([#250])

### Changed

- **Breaking:** a `make:*` command exits with status 1 when the file already exists and `--force` is not given, also with `--dry-run`. Before, it printed an error and exited with status 0. A script that runs a generator twice must pass `--force` or expect the failure ([#220])
- **Breaking:** `ClassFileGenerator::write()` returns a `GenerationStatus` instead of a `bool` ([#220])
- **Breaking:** the `make:*` commands take a `Scaffolder` instead of a `ClassFileGenerator` in their constructor. `make:post-type` and `make:model` also take `ProjectConventions` ([#220])
- **Breaking:** `make:post-type` writes `app/Models/<Name>.php`, a class named after the post type (`Event`, not `EventPost`) that extends `Studiometa\Foehn\Models\Post`, instead of `app/PostTypes/<Name>Post.php` extending `Timber\Post` ([#220])
- A generated class imports its parent class (`extends Post`, not `extends \Timber\Post`) ([#220])
- `make:*` commands print their next steps one line each ([#220])
- `@studiometa/foehn-vite-plugin` publishes its `skills/` directory to npm, so its skill is in `node_modules/` after `npm install` ([#221])
- The demo writes its portfolio with six seeders in `theme/app/Seeders/` instead of `database/seed.php`. `database/restore.sh` and the Fly entrypoint run `wp foehn seed` ([#226])
- A class whose attribute contract is broken (`#[AsPostType]` on a class that does not extend `Timber\Post`, `#[AsBlock]` without `BlockInterface`, an invalid `#[AsPostMeta]`…) is skipped and recorded instead of stopping discovery with an exception, so every other class still registers. The records are kept in the discovery cache, and `debug` raises each one as a PHP warning instead of logging only the failures of opt-in hooks. A project that relied on the exception must now read `problems` ([#237])
- A class that `#[AsCliCommand]`, `#[AsSeeder]`, `#[AsTwigExtension]`, `#[AsCron]` or `#[AsJob]` skipped, and a class in `hooks` that does not exist, are now recorded as problems instead of being skipped without a word ([#237])
- `TimberViewEngine` throws `Studiometa\Foehn\Views\ViewRenderingFailed`, still a `RuntimeException`. A Twig error keeps its message, its template and its line, names the view that was asked for, and is the previous exception. A missing view names every view tried, the directories Timber searched and the file to create ([#237])
- `TimberViewEngine::exists()` asks Timber's loader, so it finds a template exactly when rendering finds it ([#237])
- `wp foehn seed`, every `make:*` command (the `foehn-acf` ones included) and `wp foehn salts:generate` refuse to run in production without `--force` or `--dry-run`. A deploy script or a production task that runs one of them must add `--force`. `seed` takes a new `--force` option. On `make:*` and `salts:generate`, `--force` still also overwrites a file or replaces keys ([#243])
- The starter's `AGENTS.md` ships with the generated block. The block replaces the "Before you write code" and "When WordPress cannot boot" sections. A project made from an earlier starter runs `wp foehn agents-md`, which adds the block at the end of its `AGENTS.md`, and can then remove the steps the block repeats ([#244])
- **Breaking:** a `#[AsCliCommand]` class of the project registers as `wp app <name>` instead of `wp foehn <name>`. There is no alias for the old name: change the cron jobs, deploy scripts and runbooks that call `wp foehn <name>` for a project command to call `wp app <name>`, or set `cliNamespace` to keep another name ([#248])
- **Breaking:** the commands of `studiometa/foehn-acf` register as `wp foehn-acf make:acf-block`, `wp foehn-acf make:field-group` and `wp foehn-acf make:options-page` instead of `wp foehn <name>`. The commands of another package that registered under `wp foehn` go under the namespace of that package. Only the commands of Føhn stay under `wp foehn`. There is no alias for the old names: change the scripts that call them ([#248])
- When two classes declare the same WP-CLI command, neither is registered, and each `wp` run prints a warning that names both classes. Before, the class registered last replaced the other ([#248])
- `wp foehn inspect cli-commands` gives the full line that runs each command, such as `wp app import:products`, `wp foehn inspect` or `wp foehn-acf make:acf-block`, instead of `foehn <name>` ([#248])
- The discovery cache version is `v2`: each command item records the namespace of its package. The first request after the update scans again, and `wp foehn discovery:generate` writes the new cache ([#248])
- The first argument of `#[AsCron]` is now `schedule`, not `interval`. Projects that write `#[AsCron(interval: …)]` must write `#[AsCron(schedule: …)]`. `AsCron::$intervalSeconds` is `null` for a cron expression; `AsCron::$expression` holds the expression. ([#249])
- **Breaking:** `studiometa/foehn` and `studiometa/foehn-acf` are now released under the GNU General Public License v3.0 or later (`GPL-3.0-or-later`), in place of the MIT License. A project that distributes code that includes them must follow the GPL. A site that is only hosted does not distribute it. Versions released before this one stay MIT. ([#254])
- `studiometa/foehn-starter`, `studiometa/foehn-installer` and `@studiometa/foehn-vite-plugin` stay MIT. `studiometa/foehn`, `studiometa/foehn-acf`, `studiometa/foehn-installer` and `@studiometa/foehn-vite-plugin` now ship their own `LICENSE` file. ([#254])
- The `# policy:` hash of the generated nginx and Apache snippets includes `cacheControl` and `responseHeaders`, so `wp foehn cache:status` reports an installed snippet as outdated until you run `wp foehn cache:config --write` again ([#251])
- `wp foehn cache:warm` no longer requests URLs that the page cache does not store: another host, a query string that the cache does not key, or a path under `excludedPaths`. ([#250])

### Removed

- **Breaking:** `WpCli::prompt()`, `WpCli::previewGeneratedFile()` and `WpCli::reportFileExists()`. The `Scaffolder` service previews and reports generated files ([#220])

### Fixed

- The starter's ddev image builds WP-CLI as the runtime image does, with the `php-cli-tools` and `react/promise` versions that PHP 8.5 does not deprecate. `ddev wp` no longer prints a `Deprecated:` line ahead of its output, so `ddev wp foehn inspect --format=json` gives valid JSON. A project made from an earlier starter can copy `.ddev/web-build/prepend.Dockerfile.wp-cli` and `.ddev/web-build/Dockerfile.wp-cli`, then run `ddev restart` ([#218])
- `make:block --interactive` names the view script Føhn loads, `assets/js/blocks/<name>.js`, instead of `assets/scripts/blocks/<name>/view.js`, which nothing loads ([#220])
- `make:menu` and `make:image-size` give Twig hints that are valid Twig: `menus['<location>'].items` and `post.thumbnail.src('<size>')`. A class call such as `PrimaryMenu::get()` is now named as PHP ([#220])
- When several `#[AsTemplateController]` classes claim the same template, the one with the lowest `priority` renders it, as the attribute documents; on a tie, the one discovered last. Wildcard patterns are tried in `priority` order. Before, `priority` was ignored and the controller discovered last always won ([#219])
- The context provider guide and API pages said that providers match WordPress template names such as `single-product`. They match the view name passed to `render()`, such as `pages/single-product` ([#219])
- In a DDEV project, `@studiometa/foehn-vite-plugin` adds the DDEV site to `server.cors`, unless `vite.config.js` sets it. A page opened on `https://<project>.ddev.site` can now load `/@vite/client` from the dev server, so HMR works there too. ([#241])

### Dependencies

- `studiometa/foehn` requires `druidfi/mysqldump-php` `^2`, which dumps the database with PDO, without a `mysqldump` binary ([#227])
- `@studiometa/foehn-vite-plugin` requires `@jridgewell/trace-mapping` `^0.3.31`. ([#241])

[#218]: https://github.com/studiometa/foehn-framework/pull/218
[#219]: https://github.com/studiometa/foehn-framework/pull/219
[#220]: https://github.com/studiometa/foehn-framework/pull/220
[#221]: https://github.com/studiometa/foehn-framework/pull/221
[#226]: https://github.com/studiometa/foehn-framework/pull/226
[#227]: https://github.com/studiometa/foehn-framework/pull/227
[#237]: https://github.com/studiometa/foehn-framework/pull/237
[#238]: https://github.com/studiometa/foehn-framework/pull/238
[#239]: https://github.com/studiometa/foehn-framework/pull/239
[#240]: https://github.com/studiometa/foehn-framework/pull/240
[#241]: https://github.com/studiometa/foehn-framework/pull/241
[#242]: https://github.com/studiometa/foehn-framework/pull/242
[#243]: https://github.com/studiometa/foehn-framework/pull/243
[#244]: https://github.com/studiometa/foehn-framework/pull/244
[#248]: https://github.com/studiometa/foehn-framework/pull/248
[#249]: https://github.com/studiometa/foehn-framework/pull/249
[#250]: https://github.com/studiometa/foehn-framework/pull/250
[#251]: https://github.com/studiometa/foehn-framework/pull/251
[#254]: https://github.com/studiometa/foehn-framework/pull/254

## 0.7.1 - 2026-11-12

### Dependencies

- Pin dependencies ([#223])
- Pin dependencies ([#224])

[#223]: https://github.com/studiometa/foehn-framework/pull/223
[#224]: https://github.com/studiometa/foehn-framework/pull/224

## 0.7.0 - 2026-11-11

### Changed

- **Breaking:** the generated `wp-config.php` reads `DISABLE_WP_CRON` from the environment and turns the pseudo-cron off by default. A host must run `wp cron event run --due-now` on a schedule (the runtime image does), or set `DISABLE_WP_CRON=false` to get the pseudo-cron back. Run `composer install` to regenerate `wp-config.php`. See [The real cron](https://studiometa.github.io/foehn-framework/guide/verification#the-real-cron) ([#216])
- Føhn writes the cron heartbeat itself: a `foehn_cron_heartbeat` event, scheduled every minute on a new `foehn_every_minute` recurrence, writes `foehn_cron_last_run` each time a real cron runs it. Any host that runs `wp cron event run --due-now` (a Forge scheduled job, a system crontab) now passes `cron-heartbeat`, not only the runtime image ([#216])
- The `real-cron` check of `wp foehn verify --profile=production` passes when `DISABLE_WP_CRON` is on. `cron-heartbeat` proves that a real cron runs ([#216])
- The runtime image's cron runs only `wp cron event run --due-now`, and logs nothing when only the heartbeat event ran ([#216])

### Removed

- **Breaking:** `FOEHN_CRON_ENABLED`. The generated `wp-config.php`, the runtime image and production verification no longer read it, and the image's cron can no longer be turned off. Use `DISABLE_WP_CRON=false` for the pseudo-cron ([#216])

[#216]: https://github.com/studiometa/foehn-framework/pull/216

## 0.6.5 - 2026-10-22

### Fixed

- A project without a lock file could not install Føhn: every `tempest/generation` release requires `nette/php-generator` at exactly `4.2.1`, which is no longer on Packagist ([tempestphp/tempest-framework#2313](https://github.com/tempestphp/tempest-framework/issues/2313)). The starter and the demo now install `4.2.3` in its place with the root alias `"nette/php-generator": "4.2.3 as 4.2.1"`, and the [installation guide](https://studiometa.github.io/foehn-framework/guide/installation) tells existing projects to add it. The code generation of the `make` commands gives the same files with `4.2.3` ([#215])

[#215]: https://github.com/studiometa/foehn-framework/pull/215

## 0.6.4 - 2026-10-13

### Changed

- Each merge into `main` releases with the `Release` workflow: it folds the `.changelog/` fragments into `CHANGELOG.md` with the version that they give, moves every package version and inter-package pin, commits, tags and creates the GitHub release, then publishes the Vite plugin, splits the packages, builds the runtime image and deploys the demo. Pull requests add a fragment in `.changelog/` instead of editing `CHANGELOG.md`, and a `Changelog` check asks for one when `packages/` or `docker/` change ([#208])

[#208]: https://github.com/studiometa/foehn-framework/pull/208

## [0.6.3] - 2026-10-06

Agents get the framework's manual, and dev mode reaches WordPress.

### Added

- Agent Skills for coding agents: `foehn`, `foehn-acf` and `foehn-vite-plugin`, one in each package. `npx skills add studiometa/foehn-framework#<version>` installs them at the release in `composer.lock`, and the [AI Agents](https://studiometa.github.io/foehn-framework/guide/ai-agents) guide documents the install, the pin and `llms.txt` ([#196])
- `#[AsBlockCategory]` registers its categories: a discovery adds them to `block_categories_all`, ahead of the existing ones, and skips a slug that is already registered. The attribute existed and was documented, but nothing read it ([#205])

### Fixed

- `npm run dev` never reached WordPress. The Vite plugin wrote the hot file at the project root while `ViteManifest::fromTheme()` reads it in the build directory, and the DDEV proxy forwarded entry requests to WordPress before Vite could serve them. The hot file now lives in `outDir` (a file name, matching `ViteManifest`'s argument), carries the address the server really listens on, and is removed on Ctrl+C and on a closed terminal; the proxy forwards only what Vite cannot serve ([#199])
- A password-protected post answered with a 500, and a protected page or a post card showed the protected content. The starter and the demo ship `pages/password.twig`, and the starter's card hides the excerpt of a protected post. Projects made from an earlier starter must add both ([#200])
- ACF blocks received ACF's raw, flat storage (`items_0_heading`, attachment IDs, unformatted values), and an empty array for field-key data in the editor preview, patterns and templates. `$fields` now holds the nested, formatted values of `get_fields()` in block context. Code that read flat keys must read the nested values, and `SpacingData::fromAcf()` takes the group value: `SpacingData::fromAcf($fields['spacing'] ?? null)` ([#201])
- `foehn-acf` required `studiometa/foehn` `^0.5`, so it could not be installed with the 0.6 framework. Every inter-package dependency now requires the exact release, and the release workflow refuses a tag that any package version or inter-package constraint does not match ([#204])

### Changed

- ACF blocks without a `category` default to `widgets`, like `#[AsBlock]`, instead of the legacy `common` that WordPress maps to `text` ([#202])
- The block docs say that `theme` is a core block category ([#198]), and the field fragments guide composes fragments with `addGroup()->addFields()` instead of an `appendFields()` acf-builder does not have ([#203])
- Pull requests are reviewed by `weareikko/code-review`, with each setting named in the workflow rather than every secret dumped, which GitHub holds as a potentially malicious workflow ([#197])

[#196]: https://github.com/studiometa/foehn-framework/pull/196
[#197]: https://github.com/studiometa/foehn-framework/pull/197
[#198]: https://github.com/studiometa/foehn-framework/pull/198
[#199]: https://github.com/studiometa/foehn-framework/pull/199
[#200]: https://github.com/studiometa/foehn-framework/pull/200
[#201]: https://github.com/studiometa/foehn-framework/pull/201
[#202]: https://github.com/studiometa/foehn-framework/pull/202
[#203]: https://github.com/studiometa/foehn-framework/pull/203
[#204]: https://github.com/studiometa/foehn-framework/pull/204
[#205]: https://github.com/studiometa/foehn-framework/pull/205
[0.6.3]: https://github.com/studiometa/foehn-framework/releases/tag/0.6.3

## [0.6.2] - 2026-09-24

The development stack outlives MinIO, and the image stops shouting.

### Fixed

- `ddev start` on the demo and the backup check in CI failed at the pull: MinIO deleted `minio/minio` from Docker Hub on 2026-09-11. RustFS takes its place as the S3 store in development and in CI — same port, path-style addressing, bucket policies for anonymous reads ([#189])
- WP-CLI in the runtime image raised some 100 `PHP Deprecated:` lines per `wp foehn verify` on PHP 8.5, from two dependencies the published 2.12.0 phar bundles. The image now builds the phar itself with `php-cli-tools` 0.12.9 and `composer/composer` 2.10, and the workflow asserts it raises none ([#188])
- The monorepo split raced itself on a release: the push of `main` and the push of the tag each started a run, and the loser left `foehn-demo` a version behind. Runs are now serialised per target repository ([#187])
- A keyed query arg with a hyphen produced an nginx variable nginx rejects, and two names meeting in one variable (`a-b`, `a_b`) are now refused by the configuration rather than keyed under each other's filter ([#193])
- `wp foehn cache:status` reported an include generated by an older release as current: the `# policy:` hash now carries a generator version ([#193])
- A demo smoke assertion compared two `WP_Query` results positionally and failed when fixture posts shared a date ([#194])
- Aborted smoke runs left `.ddev/nginx/foehn-page-cache.conf` and `.phpunit.smoke.cache/` behind as untracked files in the starter and the demo; both are ignored ([#191])

### Changed

- The bracketed spelling of a multi-value filter, `?genre[]=rock&genre[]=jazz`, is served by nginx like the comma spelling, instead of falling through to the `advanced-cache.php` drop-in. nginx computes exactly the key PHP computes or declines: mixed spellings, repeated bare args, empty members and more than five members go to PHP ([#193])
- Codecov grades the page-cache paths, whose serve path only the integration job exercises, under a separate `pagecache` patch status at 70%, and excludes them from the default patch status ([#192])
- The roadmap names the current release, and issue #151 (ImageTransformer) is closed as shipped in 0.5.4 ([#190])

[#187]: https://github.com/studiometa/foehn-framework/pull/187
[#188]: https://github.com/studiometa/foehn-framework/pull/188
[#189]: https://github.com/studiometa/foehn-framework/pull/189
[#190]: https://github.com/studiometa/foehn-framework/pull/190
[#191]: https://github.com/studiometa/foehn-framework/pull/191
[#192]: https://github.com/studiometa/foehn-framework/pull/192
[#193]: https://github.com/studiometa/foehn-framework/pull/193
[#194]: https://github.com/studiometa/foehn-framework/pull/194
[0.6.2]: https://github.com/studiometa/foehn-framework/releases/tag/0.6.2

## [0.6.1] - 2026-09-03

A new project gets the version on the tag, and a suite it can run.

### Fixed

- `composer create-project studiometa/foehn-starter` installed the previous minor: the starter required `^0.5`, and a caret on a `0.x` version pins the minor ([#185])
- A project created from the starter could not run the smoke suite it was given — no Pest, no PSR-4 mapping for its support classes, and a bootstrap that resolved outside the project ([#185])
- `composer test` in a generated project failed on the starter's own packaging test, which reads a file the archive does not carry ([#185])
- Two smoke teardowns ran for cases they had skipped, one warning and one writing a config file into the project ([#185])

### Changed

- The starter and the demo pin `studiometa/foehn` and `studiometa/foehn-installer` to an exact version rather than a range, so `create-project` installs a combination somebody has run. The release workflow refuses a tag its own starter would not install ([#185])

[#185]: https://github.com/studiometa/foehn-framework/pull/185
[0.6.1]: https://github.com/studiometa/foehn-framework/releases/tag/0.6.1

## [0.6.0] - 2026-09-03

A deploy can refuse to finish.

### Added

- Page-local HTML section rendering through `?foehn_sections=...`, with `foehn_section()` and `foehn_section_url()` Twig helpers, active Twig context, atomic multi-section responses, and lazy loading through `@studiometa/ui` `LazyInclude` ([#164])
- One page-cache invalidation service, `PageCache\Invalidator`, with full, section-only and per-URL clearing. Every runtime caller uses it ([#174])
- Non-production sites are kept out of the search index: `noindex, nofollow`, an `X-Robots-Tag`, `Disallow: /` and no core sitemaps. Production registers nothing ([#175])
- The runtime image's cron records a `foehn_cron_last_run` heartbeat after a successful pass ([#176])
- `wp foehn verify --profile=updates`, a CI gate that fails on the PHP and WordPress diagnostics raised while the site boots ([#177])
- A Føhn admin page and admin-bar cache controls for `manage_options`, POST-only and nonce-protected ([#178])
- `wp foehn verify --profile=production`, a deployment gate over environment, debug, indexing, salts, cron and page-cache storage ([#179])

### Changed

- **Breaking:** `Env::get()` resolves `wp_get_environment_type()`, the `WP_ENVIRONMENT_TYPE` constant, that environment variable, the `WP_ENV` alias, then `production`; `PageCacheConfig::environment()` delegates to it ([#174], [#183])
- **Breaking:** `Env::isLocal()` is true for `local` only, no longer for `development` ([#174])
- **Breaking:** `Purger::__construct()` and `PageCacheClearCommand::__construct()` take a `PageCache\Invalidator` instead of a `PageCache\Store` ([#174])
- **Breaking:** a deletion count means stored response bodies, so `Store::flush()`, `forget()`, `forgetPaginated()`, `sweep()` and `wp foehn cache:clear` report about half what they did ([#174])
- CI runs on every pull request, not only those targeting `main` ([#174])

### Removed

- **Breaking:** the REST/JSON Render API, its configuration, hook, and `/wp-json/foehn/v1/render` route. Section rendering now uses normal page URLs and permanently reserves the namespaced `foehn_sections` query parameter. See the [migration guide](docs/guide/section-rendering.md#migrate-from-the-render-api) ([#164])
- **Breaking:** `APP_ENV` is no longer read. Set `WP_ENVIRONMENT_TYPE`, or `WP_ENV` which is kept as an alias — a site left on `APP_ENV` resolves to `production` silently, which makes the page cache eligible and stands the indexing guard down ([#174], [#183])

[#164]: https://github.com/studiometa/foehn-framework/pull/164
[#174]: https://github.com/studiometa/foehn-framework/pull/174
[#175]: https://github.com/studiometa/foehn-framework/pull/175
[#176]: https://github.com/studiometa/foehn-framework/pull/176
[#177]: https://github.com/studiometa/foehn-framework/pull/177
[#178]: https://github.com/studiometa/foehn-framework/pull/178
[#179]: https://github.com/studiometa/foehn-framework/pull/179
[#183]: https://github.com/studiometa/foehn-framework/pull/183
[0.6.0]: https://github.com/studiometa/foehn-framework/releases/tag/0.6.0

## [0.5.10] - 2026-08-26

The first backup of a site's life finishes.

### Fixed

- Enabling backups on a site whose bucket did not exist yet produced a job that never finished ([#162])

  The order was the intuitive one — ask `restic cat config` whether a repository is there, create one if not. But when the _bucket_ is missing that question is not answered "no": it returns an error Restic classes as worth retrying, and retries it with backoff, unbounded. Measured against a missing bucket, `cat config` had still not returned after ten minutes while `restic init` answered in two seconds.

  `init` runs first now, and its refusal to touch an existing repository is read as the "yes, there is one" it actually is. Anything else — a bad key, an unreachable endpoint — still stops the run, because the alternative is backing up into nowhere and reporting success. `init` also creates the bucket, which is what makes a first run work where nothing has created one yet.

### Changed

- CI runs a backup end to end, against a real MinIO and a real MariaDB, instead of only checking that one was scheduled — the gap the above fell through. It asserts that the first run creates the bucket inside a time bound the old code could not meet, that the second run does not claim to create anything, that the restore drill recognises the snapshot, that a dump dying halfway stores no snapshot, and that unusable credentials fail loudly ([#162])

[#162]: https://github.com/studiometa/foehn-framework/pull/162
[0.5.10]: https://github.com/studiometa/foehn-framework/releases/tag/0.5.10

## [0.5.9] - 2026-08-26

The embedded database survives its first restart.

### Fixed

- The `-db` variant lost its data directory to the platform on every boot after the first. A mounted volume does not keep the ownership the image gave it — Fly applies `uid: 0, gid: 0` and `chmod 0755` to the mount point each time it mounts — so a directory `mariadb-install-db` had handed to `mysql` was root's again by the next start, and MariaDB died on the first file it had to create ([#161])

  It failed in a way that hid the cause: the files inside kept their ownership, so the server read the whole dataset perfectly and aborted with `Can't create/write to file './ddl_recovery.log' (Errcode: 13 "Permission denied")`, which reads like corruption and is a directory mode. The first boot always worked, so the failure waited for the first restart — by which time the volume held data.

  A docker volume inherits the image's ownership and never reproduces it, which is why this reached a real machine before it was caught. The data directory is now handed back to `mysql` on every boot, and CI re-owns the mount point to root between two boots on purpose and asserts the data comes back.

[#161]: https://github.com/studiometa/foehn-framework/pull/161
[0.5.9]: https://github.com/studiometa/foehn-framework/releases/tag/0.5.9

## [0.5.8] - 2026-08-26

A site can back its database up, and can carry it.

### Added

- Scheduled database backups: a `mariadb-dump` streamed into a [Restic](https://restic.net) repository on S3-compatible storage, with grandfather-father-son retention, a weekly prune and a weekly restore drill. Off unless a site sets `BACKUP_ENABLED=true`, and reached through the `DB_*` secrets a site already defines, so it works against an external database and keeps working unchanged when the database moves into the container ([#158])

  One dump stream, not one per tier: a snapshot at midnight on the first of the month is the hourly, daily, weekly and monthly backup at once, and `restic forget` decides which tiers each satisfies afterwards. Verified against a spread of 94 snapshots — the policy keeps exactly 12 hourly, 7 daily, 8 weekly and 12 monthly.

  The dump is handed to Restic with `--stdin-from-command` and never piped into it. A pipeline takes its exit status from the last command, so a dump that dies halfway is stored as a valid snapshot and found during a restore; measured both ways, the pipeline stores the truncated file and exits 0 while this stores nothing and exits 1.

  A weekly restore drill comes with it, because every failure mode here is silent and `restic check` cannot see any of them — it verifies the repository holds what it claims, not that what it holds is a database. `BACKUP_VERIFY_ENABLED=false` opts out; switch it off last.

- A `-db` image variant, `ghcr.io/studiometa/foehn-wordpress:<version>-db`, that runs MariaDB in the site container — so a small site is one app instead of an `<app>`/`<app>-db` pair ([#159])

  A tag and not a runtime flag: the server is 187 MB installed, which in the base image would be charged to every site including the ones that will never start a database, and a flag puts a topology decision somewhere it can be set wrong. Both tags are built and checked by the same workflow run before either is pushed, so they cannot ship from different commits.

  The variant creates the database and user from the same `DB_*` secrets and points `DB_HOST` at its own socket, so moving a site is one line in its Dockerfile. Rehearsed on a real site: 31 tables restored with production's row counts, the page cache still served by nginx, and 277 MB peak for the whole container under 6368 requests forced through PHP and MariaDB. It needs a volume, `kill_timeout = "30s"` so InnoDB shuts down cleanly, and a health-check `grace_period`.

  Small sites only — tens of megabytes, read-dominated, one machine. Larger projects stay on the plain image, which is the default and unchanged: no `mariadbd` binary, no extra process, nothing to opt out of.

### Fixed

- `wp db` works. `mariadb-client` was missing from the runtime image, so every `wp db` subcommand failed with `env: can't execute 'mysql'` — WP-CLI shells out to the legacy `mysql` and `mysqldump` names. Confirmed against the published 0.5.7 and against this release ([#158])

[#158]: https://github.com/studiometa/foehn-framework/pull/158
[#159]: https://github.com/studiometa/foehn-framework/pull/159
[0.5.8]: https://github.com/studiometa/foehn-framework/releases/tag/0.5.8

## [0.5.7] - 2026-08-25

The page cache installs itself.

### Added

- The image installs Føhn's page cache rules itself, generated at boot from the site's own `page-cache.config.php` — so a project neither writes them nor commits them, and they cannot fall behind the configuration beside them ([#157])

  Generated rather than shipped, because they are not fixed: the cache path, the query arguments that are keyed and the ones ignored all come from that configuration, and the file carries a hash of it. A copy baked into the image would be right for the default and quietly wrong for anything else — and serving one visitor's page to another is the failure a page cache has.

  If generating fails, most likely a database that is not up yet, the site falls back to the drop-in at `wp-content/advanced-cache.php`, which serves the same stored files and needs no webserver configuration. Measured on one site: 1.3ms through nginx, 2.8ms through the drop-in, 95ms rendering. `FOEHN_PAGE_CACHE_CONFIG=false` opts out, and a project that generates the rules itself keeps them.

[#157]: https://github.com/studiometa/foehn-framework/issues/157
[0.5.7]: https://github.com/studiometa/foehn-framework/releases/tag/0.5.7

## [0.5.6] - 2026-08-25

A runtime to deploy onto, so a project stops writing the webserver rules the framework already generates.

### Added

- Add a WordPress runtime image, published to `ghcr.io/studiometa/foehn-wordpress` as `latest`, with a release number to pin one. A project inherits it in a `FROM` line, copies its own code, and configures nothing ([#156])

  Føhn generates webserver rules and spells its image cache into a path a webserver can assemble, but neither is worth anything until something installs them — and until now that was every project, by hand, once each. The image carries the media proxy and the `/_image/` cache, both rendered at boot from the `S3_UPLOADS_*` variables WordPress already reads; the scheme and the client's address recovered from the proxy in front; WP-CLI; and a health endpoint that fails when PHP is down rather than only when nginx is. Anything a project leaves in `config/nginx/*.conf` is picked up, which is where `wp foehn cache:config --server=nginx --write` writes the page cache.

[#156]: https://github.com/studiometa/foehn-framework/issues/156
[0.5.6]: https://github.com/studiometa/foehn-framework/releases/tag/0.5.6

## [0.5.5] - 2026-08-25

Two faults that only appear against object storage, and one that only appears on a library which has outlived its own image sizes.

### Added

- Add `ContentImageHooks`, so the images pasted into the editor are sized by the configured transformer instead of by the intermediate files WordPress cut at upload time. Opt-in in `foehn.config.php`, and inert with no transformer configured ([#155])

  The sizes an editor's image is offered at are decided the day it is uploaded, from whatever was registered then — a new size does nothing for a library that already exists. Worse, the metadata that lists them is a claim rather than a fact: it outlives the files it names, so a library that has lost its intermediate files goes on advertising widths that 404, in `srcset`, where no page reports it and no editor can see it. Every candidate is now derived from the original, so nothing is claimed that cannot be produced.

  It hooks `wp_content_img_tag` and not `wp_calculate_image_srcset`, which looks like the right one and is not: that filter returns early when the metadata lists no sizes, which is exactly the case this repairs.

### Fixed

- Serve a transform on the request that builds it, against a bucket whose reads cannot be streamed. `GlideRoute` used `Server::outputImage()`, which reads the freshly written image back with `readStream()` — that asks the S3 adapter for `@http.stream`, and the body it returns is not seekable on every provider. Against Tigris the SDK's own rewind throws `Stream is not seekable`, so the miss could never be answered, while the transform itself sat in the bucket perfectly intact. The route now reads the image rather than streaming it, which is bounded work: `maxSize` caps both sides of a transform ([#154])

  The symptom was worse than a failed image, and worth recognising: `outputImage()` sends `Content-Length` _before_ it reads, so the failure left the length of an image promised and a short error body delivered. nginx waited for bytes that never came and logged `upstream prematurely closed FastCGI request`; the reader got no response at all, not a 404. Every error this route could raise arrived that way. The image is now built and read before a single header goes out, so the failure path can still answer.

[#154]: https://github.com/studiometa/foehn-framework/issues/154
[#155]: https://github.com/studiometa/foehn-framework/issues/155
[0.5.5]: https://github.com/studiometa/foehn-framework/releases/tag/0.5.5

## [0.5.4] - 2026-08-24

Image transforms at an arbitrary size, for the crops `#[AsImageSize]` cannot register ahead of time.

### Added

- Add an `ImageTransformer` abstraction so a template asks for a size without naming who produces it, and a project swaps provider in `foehn.config.php` rather than in every template. `NullTransformer` is the default and returns the URL it was given, so nothing changes until a project asks ([#151])
- Add `GlideTransformer`, a self-hosted driver over `league/glide` — a `suggest`, so nothing pulls `intervention/image` into a project that does not transform images. It follows the uploads: directories on local disk, prefixes of the same bucket under `humanmade/s3-uploads`, reading where the plugin writes and caching beside it. It reuses the plugin's own S3 client, so the endpoint, path-style addressing and checksum settings a non-AWS bucket needs — none of which are constants — apply to transforms too ([#151])
- Add `image_url()` to Twig, and `ImageCacheHooks` to forget an image's transforms when the image itself changes — a cache key is built from the path and the transform, never from the content, so a cropped image would otherwise serve its old pixels indefinitely ([#151])
- **Demo:** Use both ways of sizing an image, because they answer different questions. Homepage cards keep a registered `#[AsImageSize]`; the plates on a project page crop to two ratios and so ask for the crop with `image_url()`. Measured there, a plate is ~220ms the first time and ~22ms after, served from the bucket by `.ddev/nginx/image-cache.conf` with no WordPress boot ([#151])

  URLs carry no signature, and that is the design rather than an omission: a signature needs a secret, so a browser could only ever replay sizes chosen in advance — which is the thing a responsive image is trying not to do. What stops `?w=9999` is that the parameters are bounded. `GlideConfig::normalise()` snaps `w` and `h` onto a grid, holds `fit` and `fm` to short lists, and drops every other key; `image_url()` and the route both run it, so a URL is valid by construction on one side and refused on the other. The allowlist is on the keys and not only their values because `Server::getAllParams()` ends with `array_merge($all, $params)` — an unknown parameter is not ignored, it wins.

  GD is the default driver because, measured on a 2777x1973 photograph, it is about twice as fast as Imagick _and_ produces smaller files — and it is the extension that is always present. See `docs/guide/images.md` for the webserver rule that serves cache hits without booting WordPress, for the rate limit that bounds how fast the parameter space can be walked, and for the one case where this transformer should not be enabled at all.

### Fixed

- Dispatch a `#[AsRewriteRule]` whose query variables all come from the URL. `matchableVars()` skipped any variable whose value was a `$matches[n]` capture, so a rule like `index.php?foehn_image=$matches[1]` — every variable captured, nothing constant — was left with nothing to match on and never reached its handler. The rewrite still matched, so the symptom was an ordinary WordPress 404 on a URL that `wp rewrite list` showed as correctly registered. A captured variable is now recorded as required-and-non-empty rather than dropped ([#151])

[#151]: https://github.com/studiometa/foehn-framework/issues/151
[0.5.4]: https://github.com/studiometa/foehn-framework/releases/tag/0.5.4

## [0.5.3] - 2026-08-21

Nine fixes to what a project actually receives from the starter. Three of them made a freshly scaffolded project unusable in ways a monorepo checkout never shows, because CI lints and tests the Vite plugin only — never the starter as a consumer sees it.

### Fixed

- **Starter:** Stop wiping the WordPress security keys on every `create-project`. The installer generated all eight into `.env` and reported doing so, then the starter's own `post-create-project-cmd` ran `copy('.env.example', '.env')` — after the installer, by definition — and put the empty template back. Every scaffold ended with no keys, silently, until the first production request, which `wp-config.php` refuses while any key is empty ([#142])
- **Starter:** Resolve `tests/php/bootstrap.php` from wherever the autoloader is, rather than by counting directory levels. It used `dirname(__DIR__, 3)` and `dirname(__DIR__, 4)`, which land inside this monorepo and outside an installed project, so the Pest suite could not start at all. The WordPress stubs do ship with `studiometa/foehn`; only the paths were wrong ([#143])
- **Starter:** Point `.oxlintrc.json` at the project's own `node_modules`. It extended `../../node_modules/@studiometa/oxlint-config`, this monorepo's hoisted install, so `oxlint` exited with a config error in any scaffolded project ([#144])
- **Starter:** Keep monorepo-only files out of the published package. `composer.local.json`/`.lock` declare `path` repositories pointing at `../foehn` and `../installer` with `minimum-stability: dev`, and `.ddev/config.yaml` shipped `post-start` hooks whose own comment says they cannot work elsewhere. The Composer-local files are now `export-ignore`d, and the ddev hooks live in `.ddev/config.monorepo.yaml` — tracked, so a fresh clone still bootstraps, and export-ignored, so a project does not inherit it ([#145])
- **Starter:** Fall back to `pages/archive` when a post type has no dedicated template. `ArchiveController` rendered one exact name, so any post type registered with `hasArchive: true` returned HTTP 500 on its archive URL until the theme also added `pages/archive-<type>.twig` — and the exception named the missing file rather than the missing fallback. `SingleController` already used `renderFirst()`. Also reads the post type from `get_queried_object()->name`, since `get_query_var('post_type')` can be an array that interpolates as `Array` ([#146])
- **Installer:** Remove theme symlinks left behind by a previous `theme-name`. Renaming it created the new link and kept the old one, so `wp theme list` showed the same directory twice and `wp theme activate` could pick a name nobody uses. Only links pointing at the theme directory are removed ([#148])
- **Installer:** Report the security keys accurately. `Generated: security keys in .env` printed on every install, including runs that correctly left existing keys alone — which made the output useless for spotting a run that did rewrite them. The no-op path now says `Security keys: already set` and writes nothing ([#148])
- **Demo:** Drop the duplicate `humanmade/s3-uploads` key in `composer.json`. Legal JSON and harmless to resolution, but flagged by editors and schema validators ([#149])

### Added

- **Starter:** A `PageController` and `pages/page.twig`. Pages — the one content type every WordPress site has — had no controller, so they bypassed the view layer entirely: WordPress rendered them its own way and a `pages/page.twig` added to the theme was never read. Resolves by slug rather than by full path, which stops being right the moment a page moves in the tree ([#147])
- **Starter:** Enable `Hooks\Cleanup\DisableGlobalStyles` by default, and document the cascade conflict it solves. WordPress prints the styles it derives from `theme.json` inline and _after_ the theme's stylesheet, so core wins on load order; with no `theme.json` those are core's defaults, and `body { padding: 0 }` flattens a gutter the theme sets. The symptom is a theme rule struck through by an inline sheet the theme never enqueued, which reads as a broken stylesheet rather than a load-order fight. Drop it from `foehn.config.php` if you adopt `theme.json` presets ([#150])
- **Starter:** A packaging test asserting the archive contains no path reaching outside the project, and no `post-create-project-cmd` overwriting `.env`

[#142]: https://github.com/studiometa/foehn-framework/issues/142
[#143]: https://github.com/studiometa/foehn-framework/issues/143
[#144]: https://github.com/studiometa/foehn-framework/issues/144
[#145]: https://github.com/studiometa/foehn-framework/issues/145
[#146]: https://github.com/studiometa/foehn-framework/issues/146
[#147]: https://github.com/studiometa/foehn-framework/issues/147
[#148]: https://github.com/studiometa/foehn-framework/issues/148
[#149]: https://github.com/studiometa/foehn-framework/issues/149
[#150]: https://github.com/studiometa/foehn-framework/issues/150
[0.5.3]: https://github.com/studiometa/foehn-framework/releases/tag/0.5.3

## [0.5.2] - 2026-08-20

### Added

- Add the `gallery` block attribute control: several attachments in one field, ordered, with thumbnails in the sidebar. `image` could not serve — `MediaUpload`'s `multiple` changes what `onSelect` receives and the value stops being a scalar
- Add the `file` block attribute control, for an attachment of any kind. `image` hard-codes `allowedTypes: ['image']`, which left audio, video and documents unreachable from a block; `file` reads the types from the schema and restricts nothing by default
- Add the `posts` block attribute control, a searchable picker for related content. It stores post ids **in the order the author arranged them** and offers move-up, move-down and remove, because a relation list is authored rather than queried. `postTypes` narrows the search; without it every viewable post type is searched. This is the one control with no core equivalent, and the main thing a theme needed ACF for
- Add the `allowedTypes` and `postTypes` editor-only schema keys, feeding the three controls above and stripped before the schema reaches WordPress

### Fixed

- Warn in debug mode when `gallery` or `posts` is declared on an attribute that is not an array. WordPress validates a block attribute against its schema and replaces a mismatch with the default, so a list control on a scalar type kept every selection on screen until the next reload and then lost all but the first — a data loss that reads as an editor bug

[0.5.2]: https://github.com/studiometa/foehn-framework/releases/tag/0.5.2

## [0.5.1] - 2026-08-20

### Added

- Publish `@studiometa/foehn-vite-plugin` to npm from the release workflow, through npm trusted publishing: the job authenticates with an OIDC token and no `NPM_TOKEN` exists anywhere. The plugin now carries the same version as every other package, `0.5.1`, and the job refuses to publish when that version does not match the tag ([#140])

### Fixed

- **Starter, demo:** Require `@studiometa/foehn-vite-plugin` at `^0.5.1` rather than `*`. `*` resolved only through the monorepo's own workspaces, so `npm install` in a project created from the starter ended on a 404 for a package that had never been published once — and `npm run build` could not have worked either, `vite.config.js` importing it ([#140])

[#140]: https://github.com/studiometa/foehn-framework/pull/140
[0.5.1]: https://github.com/studiometa/foehn-framework/releases/tag/0.5.1

## [0.5.0] - 2026-08-20

### Added

- Add `ViteManifest` for enqueuing Vite builds, with dev-server, imported-CSS and ES-module handling ([#137])
- Add `StudiometaUi` hook class registering the `@ui` and `@svg` Twig namespaces; `studiometa/ui` stays a `suggest` ([#138])
- **Starter, demo:** Autoload js-toolkit components from a manifest, and `@studiometa/ui` components through `@studiometa/ui/autoload` ([#138])
- **Demo:** A photographer's portfolio — four page types, Swiss design, 30 credited Unsplash photographs — with the database and media committed and `database/restore.sh` to mount it ([#137])
- Serve uploads from the site's own domain with `S3_UPLOADS_DISABLE_REPLACE_UPLOAD_URL` and a webserver rule, instead of the bucket hostname ([#137])
- Offload uploads to object storage by integrating `humanmade/s3-uploads`: `wp-config.php` defines the `S3_UPLOADS_*` constants from the environment, and `S3UploadsEndpoint` supplies the endpoint filter for R2, Scaleway and MinIO ([#135])
- Add `#[AsBlockBinding]` to register a block bindings source for computed attribute values; declared `#[AsPostMeta]` needs none, being bindable through core's `core/post-meta` ([#129])
- Add `#[AsSettingsPage]`, with a Twig form and `Setting::string()`/`bool()`/`int()`/`number()`; no field abstraction, by decision ([#128])
- Add `#[AsRewriteRule]` and `RewriteHandlerInterface`, flushing only when the declared set changes; `wp foehn rewrite:flush` forces it ([#127])
- **Breaking:** Move the ACF layer to `studiometa/foehn-acf`. Classes keep their namespaces, so a project adds one `composer require` and changes no imports ([#125])
- Add `#[AsPostMeta]` for typed post meta with a REST schema, so custom fields no longer need ACF ([#123])
- Add `wp foehn discovery:list`, reporting every discovery, its phase, its items and their attribute arguments ([#122])
- Add `#[AsDiscovery]`, and discover discovery classes themselves, so a package or a theme can add one ([#121])
- Add a static page cache serving stored HTML before WordPress boots ([#124])
- Page cache: nginx, Apache and a PHP drop-in reader, all computing the same filename; `wp foehn cache:config --server` emits the snippet ([#124])
- Page cache: event-driven invalidation on post, term, menu, option and theme changes ([#124])
- Page cache: query args are normalised and `ignoredQueryArgs` dropped, so tracking parameters do not fragment the cache ([#124])
- Page cache: non-ASCII permalinks resolve to a single cache file across percent-escape casing ([#124])
- Add `wp foehn cache:clear`, `cache:status`, `cache:config` and `cache:warm` ([#124])
- WordPress security keys are read from the environment, listed in `.env.example`, or set in `config/wordpress-salts.config.php` ([#120])
- Add `wp foehn salts:generate` for rotating WordPress security keys ([#120])
- The discovery cache fills itself: a request that scans writes what it found, and `composer install` clears it ([#119])
- Config files may be named for an environment — `foehn.production.config.php` — and are read only there ([#118])
- **Starter:** An integration smoke test run in CI against a real WordPress in ddev, on a cold and a warm discovery cache
- Add tests for `studiometa/foehn-installer`, which had none, and run every package's suite in CI
- Add `#[AsCron]` attribute for recurring background jobs via Action Scheduler ([db208f7], [#111], [#110]):
- Add `#[AsJob]` attribute for async job dispatch with typed DTO payloads ([db208f7], [#111], [#110]):
- Add `HookNameResolver` for deterministic hook names derived from FQCN ([1a728f9], [#111])
- Add `CacheInterface` contract and `TransientCache` implementation for dependency injection ([#96])
- Add `TaggedCache` for tag-based cache invalidation via `CacheInterface::tags()` ([#96])
- Add `Arrayable` interface and `HasToArray` trait for typed DTO context composition ([#97])
- Add built-in DTOs for common ACF field patterns ([#97]):
- Widen `compose()` return type to `array|Arrayable` on block interfaces ([#97])
- **Starter:** Add Hero block example demonstrating DTO context composition ([#97])
- **New package:** `@studiometa/foehn-vite-plugin` — Vite plugin for front-end bundling ([#89]):
- Add fluent `PostQueryBuilder` for null-safe query building ([#91], [#100]):
- Add `QueriesPostType` trait with `query()`, `all()`, `find()`, `first()`, `count()`, `exists()` ([#91], [#100])
- Add `PostTypeRegistry` for class-to-post-type mapping ([#91], [#100])
- Add `Foehn\Models\Post` and `Foehn\Models\Page` base classes with query support ([#91], [#100])
- Add Starter Theme documentation with quick start guide and feature overview ([#101])
- Add `TemplateContext` class for typed template controller context ([#107]):

### Changed

- **Breaking:** Split `packages/starter` in two. `studiometa/foehn-demo` takes the demonstrations and the exhaustive test suites; the starter keeps only what a new project cannot start without ([#130])
- **Starter:** `HeroBlock` is a native block and the starter requires no ACF at all ([#126])
- **Breaking:** `DiscoveryRunner::getDiscoveryPhases()` and `getAllDiscoveryClasses()` are removed; `hasRun()` takes a `DiscoveryPhase`. A discovery's phase lives on `#[AsDiscovery]`, and within a phase they apply in class-name order
- **Breaking:** Discovery is built on `tempest/discovery` rather than Foehn's own scanner, with locations from Composer's `installed.json`. `ClassScanner`, `DiscoveryLocation`, `DiscoveryCache`, `WpDiscoveryItems`, `AttributeCodec`, `CacheableDiscovery` and `WpDiscovery` are gone
- Discovery items are cached as attribute instances through `symfony/cache`, so no discovery describes a cache format. The cache is written per location, and `discovery:status` reports how many locations are warm
- WP-CLI commands are registered under `wp foehn` rather than `wp tempest`
- `discovery:warm` is removed: it and `discovery:generate` did the same thing, and the deployment documentation already used `generate`
- The framework's `Models\Post` and `Models\Page` now register as Timber's class map entries for `post` and `page`, as their `#[AsTimberModel]` attributes ask. A model of your own for the same type still wins
- `Kernel::boot()`'s configuration array is a default that a `foehn.config.php` overrides wholesale
- Upgrade PHP dependencies: Tempest `^3.4` → `^3.18`, Timber `^2.0` → `^2.5`, Pest `^3.0` → `^5.1` (PHPUnit 13), Mago `^1.8` → `^1.46`, `composer/composer` `^2.0` → `^2.10`, ACF Pro stubs `^6.5` → `^6.8`, `studiometa/webpack-config` `^6.3` → `^6.4`
- Declare `tempest/support` as a direct dependency of `studiometa/foehn` — `Filesystem` and `str()` were used across ~15 files but only resolved transitively
- **Starter:** Upgrade WordPress `^6.7` → `^7.0`
- Upgrade front-end dependencies: Vite `^8`, Vitest `^4`, TypeScript `^7.0`, Tailwind `^4.3`, js-toolkit `^3.9`, Playwright `^1.62`, and others
- Widen the `@studiometa/foehn-vite-plugin` Vite peer range to `^6 || ^7 || ^8`
- Run Pest from the monorepo root with `--test-directory`; Pest 5 resolves the test path from the Composer root, not the working directory
- Bump CI to Node 24 — lint-staged 17 requires Node >= 22.22.1
- A discovered item is the attribute instance plus the reflection facts it lacks, rather than a flattened copy, so `itemToCacheable()` and the per-discovery cache plumbing are gone
- `getCacheableData()`, `restoreFromCache()` and `wasRestoredFromCache()` are part of the `WpDiscovery` interface; every discovery is cacheable, so the three `method_exists()` probes are gone
- Bump the discovery cache schema to `2`. A cache written by an earlier version is rejected and rebuilt on the next request
- Generated `make:` files are built by `ClassFileGenerator`, setting attribute arguments structurally rather than by matching literals; a substitution that finds no target fails instead of emitting the placeholder
- Generated class files now declare `strict_types=1`
- Refactor `DiscoveryRunner` to use `runPhase()` loop, reducing code duplication ([aa22c38], [#111])
- **BREAKING:** Require PHP 8.5+ and Tempest Framework v3.0 ([#98])
- **BREAKING:** Remove static `Helpers\Log` helper — use Tempest Logger (`tempest/log`) instead ([#96])
- **BREAKING:** Remove static `Helpers\Cache` helper — use injectable `CacheInterface` instead ([#96])
- **BREAKING:** `TemplateControllerInterface::handle()` now receives typed `TemplateContext` parameter ([#107])
- **BREAKING:** `ContextProviderInterface::provide()` now receives and returns `TemplateContext` ([#107])
- **BREAKING:** `ViewEngineInterface::render()` and `renderFirst()` now accept `array|object` context ([#107])
- Replace `\Tempest\get()` with injected `Container` in `HookDiscovery` and `TwigExtensionDiscovery` ([#96])

### Fixed

- `ConfiguresPostType` and `ConfiguresTaxonomy` never applied, so a post type's rewrite slug was dropped and its archive answered 404 ([#137])
- **Starter, demo:** Built assets were never enqueued, and Vite built outside the theme where nothing is served ([#137])
- **Demo:** `ArchiveController` threw on a post type archive with no template of its own; it falls back now ([#137])
- `config/*.config.php` loaded before `.env`, so project config could not read the project's environment ([#133])
- **Security:** Every install ran on WordPress security keys derived from the web root path, which are guessable and forgeable ([#120])
- The framework's own discoverables never registered, so its Twig extensions and CLI commands were absent ([#118])
- `*.config.php` files were never read, so every project config file did nothing ([#118])
- `#[SkipDiscovery]` was ignored by the scanner, so `make:` command stubs registered their example attributes ([#118])
- **`make:field-group`:** `--post-type`, `--taxonomy` and `--page-template` were ignored, leaving every generated field group located on `post`
- **`make:controller`:** `--templates` with more than one template generated broken code
- Fix a fatal error in the starter config and in four doc pages: `DiscoveryCacheStrategy` was imported from `Tempest\Core`, which no longer exists — it lives in `Tempest\Discovery`
- **Vite plugin:** Import `fast-glob` as a default export — `import { glob }` is not resolvable from real Node ESM and broke every consumer build
- **Vite plugin:** Rename the `vite-plugin-dts` option `rollupTypes` to `bundleTypes` and add the now-optional `@microsoft/api-extractor` peer; without both, v5 silently emitted per-file declarations and never wrote `dist/index.d.ts`
- **Vite plugin:** Correct `.oxfmtrc.json`, which used Biome option names (`indentWidth`, `lineWidth`, …) and was therefore ignored
- **Vite plugin:** Replace `__dirname` with `import.meta.dirname` in `vite.config.ts` for Vite's native config loader
- **Starter:** Remove a duplicate `createFakeViewEngine()` in `HeroBlockTest`, which shadowed the one in `Pest.php` and made the file fatal once Pest loaded `Pest.php`
- **Starter:** Exclude `vendor/**` from Vitest — the framework's Node-only editor test was being collected into the browser suite
- Remove unpaired `restore_error_handler()` / `restore_exception_handler()` calls in `DispatchHelperTest`; nothing installs handlers any more, so they popped PHPUnit's own and PHPUnit 13 fails the run as risky
- Replace `->method()->with()` with `->expects($this->once())->method()->with()` in `RenderApiTest`, deprecated in PHPUnit 13 and removed in 14
- Fix CI lint/analyse failures by removing obsolete `mago:install-binary` step ([3699f4d], [#111])

## [0.4.1] - 2026-02-10

### Changed

- **Installer:** Copy `.env.example` to `.env` during `composer install` ([aabcca6], [#86])
- **Starter:** Remove `.env` hook from DDEV config ([aabcca6], [#86])
- **Starter:** Remove project name from DDEV config to inherit from folder ([8525092])

### Fixed

- **Starter:** Add `index.php` file required by WordPress for standalone themes ([df9c428], [#85])
- **Starter:** Disable DDEV settings management ([df9c428], [#85])
- **Starter:** Refactor menus and image sizes to use dedicated classes ([df9c428], [#85])
- **Starter:** Fix `FoehnConfig` parameter name (`discoveryCacheStrategy`) ([df9c428], [#85])
- **Starter:** Fix controllers to implement `TemplateControllerInterface` ([df9c428], [#85])
- **Starter:** Fix taxonomies to extend `Timber\Term` ([df9c428], [#85])
- **Starter:** Add `front-page` to ArchiveController templates ([df9c428], [#85])
- **Starter:** Fix deprecated `post.preview` usage in card-post template ([df9c428], [#85])
- **Starter:** Move `index.php` to correct theme folder ([f1526a3])

## [0.4.0] - 2026-02-10

### Added

- Transform repository into a monorepo with three packages ([8919d50], [#83]):
  - `studiometa/foehn` — core framework (moved to `packages/foehn/`)
  - `studiometa/foehn-installer` — Composer plugin that generates WordPress web root, symlinks, and wp-config.php ([76b2597])
  - `studiometa/foehn-starter` — starter theme with models, taxonomies, hooks, controllers, templates, and DDEV config ([5e5e3a0])
- Add `GenericLoginErrors` security hook to prevent username enumeration on login ([7825d3a])
- Add `vlucas/phpdotenv` as framework dependency for `.env` file loading ([42e807c])
- Add monorepo split CI workflow to distribute packages to read-only repos on tag push ([770a69f], [3231e72])
- Add DDEV configuration for starter theme with automated WordPress setup ([0e43f8b])

### Changed

- **BREAKING:** Repository renamed from `studiometa/foehn` to `studiometa/foehn-framework` ([960692a])
- Starter theme follows documented conventions: `Controllers/`, `ContextProviders/`, `Taxonomies/` separate from `Models/`, `templates/` with `layouts/components/pages/` ([456f5d1], [f59a3ba])
- Update all documentation to use `templates/` directory and `Taxonomies/` namespace ([30e76fd])
- Update Mago guard rules: `Models` restricted to `Timber\Post`, new `Taxonomies` rule ([30e76fd])

## [0.3.0] - 2026-02-09

### Added

- Add `Cache::tags()` for tagged cache invalidation ([a149b4f], [#78])
- Add `DiscoveryLocation` and `WpDiscoveryItems` for location-aware discovery ([3d0cd34], [#79])
- Add `ClassScanner` for dedicated PSR-4 class scanning ([553efa7], [#79])
- Add `QueryFiltersConfig` and `QueryFiltersHook` for URL-based archive filtering ([b587b62], [#77])
- Add `QueryExtension` with `query_*` Twig helpers for filter UI building ([b587b62], [#77])
- Add Render API REST endpoint for cacheable template rendering via AJAX ([504fe3b], [#67])
- Make `FoehnConfig` discoverable via `app/foehn.config.php` ([4cab60d], [#80])
- Add API documentation for all config classes, discovery system, and view engine ([20246ee], [#80])
- Add configuration and custom discovery guides ([4a35cb2], [#80])
- Add comprehensive migration guide from wp-toolkit to Føhn ([6fa9cc8], [#81])

### Changed

- **BREAKING:** Align `WpDiscovery` interface with Tempest conventions: `discover()` now receives `DiscoveryLocation`, items managed via `WpDiscoveryItems` ([3d0cd34], [#79])
- **BREAKING:** Discovery cache format changed to location-grouped structure (`array<string, array<string, list<array>>>`) ([3d0cd34], [#79])

### Fixed

- Fix user config files being overwritten by framework defaults ([73d9443], [#74])

[#89]: https://github.com/studiometa/foehn-framework/pull/89
[#91]: https://github.com/studiometa/foehn-framework/pull/91
[#96]: https://github.com/studiometa/foehn-framework/pull/96
[#97]: https://github.com/studiometa/foehn-framework/pull/97
[#98]: https://github.com/studiometa/foehn-framework/pull/98
[#100]: https://github.com/studiometa/foehn-framework/pull/100
[#101]: https://github.com/studiometa/foehn-framework/pull/101
[#107]: https://github.com/studiometa/foehn-framework/pull/107
[#110]: https://github.com/studiometa/foehn-framework/pull/110
[#111]: https://github.com/studiometa/foehn-framework/pull/111
[#118]: https://github.com/studiometa/foehn-framework/pull/118
[#119]: https://github.com/studiometa/foehn-framework/pull/119
[#120]: https://github.com/studiometa/foehn-framework/pull/120
[#121]: https://github.com/studiometa/foehn-framework/pull/121
[#122]: https://github.com/studiometa/foehn-framework/pull/122
[#123]: https://github.com/studiometa/foehn-framework/pull/123
[#124]: https://github.com/studiometa/foehn-framework/pull/124
[#125]: https://github.com/studiometa/foehn-framework/pull/125
[#126]: https://github.com/studiometa/foehn-framework/pull/126
[#127]: https://github.com/studiometa/foehn-framework/pull/127
[#128]: https://github.com/studiometa/foehn-framework/pull/128
[#129]: https://github.com/studiometa/foehn-framework/pull/129
[#130]: https://github.com/studiometa/foehn-framework/pull/130
[#133]: https://github.com/studiometa/foehn-framework/pull/133
[#135]: https://github.com/studiometa/foehn-framework/pull/135
[#137]: https://github.com/studiometa/foehn-framework/pull/137
[#138]: https://github.com/studiometa/foehn-framework/pull/138
[0.5.0]: https://github.com/studiometa/foehn-framework/releases/tag/0.5.0
[0.4.1]: https://github.com/studiometa/foehn-framework/releases/tag/0.4.1
[aabcca6]: https://github.com/studiometa/foehn-framework/commit/aabcca6
[8525092]: https://github.com/studiometa/foehn-framework/commit/8525092
[f1526a3]: https://github.com/studiometa/foehn-framework/commit/f1526a3
[3231e72]: https://github.com/studiometa/foehn-framework/commit/3231e72
[0.4.0]: https://github.com/studiometa/foehn-framework/releases/tag/0.4.0
[8919d50]: https://github.com/studiometa/foehn-framework/commit/8919d50
[#83]: https://github.com/studiometa/foehn-framework/pull/83
[76b2597]: https://github.com/studiometa/foehn-framework/commit/76b2597
[5e5e3a0]: https://github.com/studiometa/foehn-framework/commit/5e5e3a0
[7825d3a]: https://github.com/studiometa/foehn-framework/commit/7825d3a
[42e807c]: https://github.com/studiometa/foehn-framework/commit/42e807c
[770a69f]: https://github.com/studiometa/foehn-framework/commit/770a69f
[0e43f8b]: https://github.com/studiometa/foehn-framework/commit/0e43f8b
[960692a]: https://github.com/studiometa/foehn-framework/commit/960692a
[456f5d1]: https://github.com/studiometa/foehn-framework/commit/456f5d1
[f59a3ba]: https://github.com/studiometa/foehn-framework/commit/f59a3ba
[30e76fd]: https://github.com/studiometa/foehn-framework/commit/30e76fd
[a149b4f]: https://github.com/studiometa/foehn-framework/commit/a149b4f
[#78]: https://github.com/studiometa/foehn-framework/pull/78
[b587b62]: https://github.com/studiometa/foehn-framework/commit/b587b62
[b587b62]: https://github.com/studiometa/foehn-framework/commit/b587b62
[#77]: https://github.com/studiometa/foehn-framework/pull/77
[504fe3b]: https://github.com/studiometa/foehn-framework/commit/504fe3b
[#67]: https://github.com/studiometa/foehn-framework/pull/67
[3d0cd34]: https://github.com/studiometa/foehn-framework/commit/3d0cd34
[#79]: https://github.com/studiometa/foehn-framework/pull/79
[20246ee]: https://github.com/studiometa/foehn-framework/commit/20246ee
[4cab60d]: https://github.com/studiometa/foehn-framework/commit/4cab60d
[4a35cb2]: https://github.com/studiometa/foehn-framework/commit/4a35cb2
[#80]: https://github.com/studiometa/foehn-framework/pull/80
[6fa9cc8]: https://github.com/studiometa/foehn-framework/commit/6fa9cc8
[553efa7]: https://github.com/studiometa/foehn-framework/commit/553efa7
[#81]: https://github.com/studiometa/foehn-framework/pull/81
[73d9443]: https://github.com/studiometa/foehn-framework/commit/73d9443
[#74]: https://github.com/studiometa/foehn-framework/pull/74
[0.3.0]: https://github.com/studiometa/foehn-framework/releases/tag/0.3.0

## [0.2.4] - 2026-02-09

### Fixed

- Include Timber global context (`site`, `theme`, `user`, etc.) in `TimberViewEngine` ([ce9e046], [#66])

[ce9e046]: https://github.com/studiometa/foehn-framework/commit/ce9e046
[#66]: https://github.com/studiometa/foehn-framework/pull/66
[0.2.4]: https://github.com/studiometa/foehn-framework/releases/tag/0.2.4

## [0.2.3] - 2026-02-05

### Added

- Add `BlockMarkupExtension` with `wp_block_start()`, `wp_block_end()` and `wp_block()` Twig functions for block pattern templates ([66d1b3d], [#63])
- Add `Cache` helper for WordPress transients with `remember()` pattern ([b68b0d1], [#64])
- Add `Log` helper for debug logging with PSR-3 style levels ([b68b0d1], [#64])

### Removed

- Remove `Validator` helper, recommend third-party packages instead ([0c1aa8f])

### Fixed

- Fix static analysis issues ([fd7f1d3])
- Fix VitePress build by escaping Twig syntax in docs ([1b5a3bb])

[66d1b3d]: https://github.com/studiometa/foehn-framework/commit/66d1b3d
[#63]: https://github.com/studiometa/foehn-framework/pull/63
[b68b0d1]: https://github.com/studiometa/foehn-framework/commit/b68b0d1
[#64]: https://github.com/studiometa/foehn-framework/pull/64
[0c1aa8f]: https://github.com/studiometa/foehn-framework/commit/0c1aa8f
[fd7f1d3]: https://github.com/studiometa/foehn-framework/commit/fd7f1d3
[1b5a3bb]: https://github.com/studiometa/foehn-framework/commit/1b5a3bb
[0.2.3]: https://github.com/studiometa/foehn-framework/releases/tag/0.2.3

## [0.2.2] - 2026-02-05

### Added

- Add `WebpackManifest` helper for enqueuing assets from `@studiometa/webpack-config` manifests ([0898fce], [#60])
- Bundle `studiometa/twig-toolkit` extension with `html_classes()`, `html_styles()`, `html_attributes()` and `{% element %}` tag ([13e1f56], [#62])

[0898fce]: https://github.com/studiometa/foehn-framework/commit/0898fce
[#60]: https://github.com/studiometa/foehn-framework/pull/60
[13e1f56]: https://github.com/studiometa/foehn-framework/commit/13e1f56
[#62]: https://github.com/studiometa/foehn-framework/pull/62
[0.2.2]: https://github.com/studiometa/foehn-framework/releases/tag/0.2.2

## [0.2.1] - 2026-02-05

### Added

- Add `WP` helper for typed access to WordPress globals (`WP::db()`, `WP::query()`, `WP::post()`, `WP::user()`) ([4f8bfc4], [#58])
- Add `Env` helper for environment detection (`Env::isProduction()`, `Env::isDevelopment()`, `Env::isDebug()`) ([4f8bfc4], [#58])
- Add `#[AsTwigExtension]` attribute for declarative Twig extension registration ([3fcddec], [#53])

### Fixed

- Fix `ViewEngineInterface` not registered in DI container for constructor injection ([c00db03], [#57])

[3fcddec]: https://github.com/studiometa/foehn-framework/commit/3fcddec
[#53]: https://github.com/studiometa/foehn-framework/pull/53
[c00db03]: https://github.com/studiometa/foehn-framework/commit/c00db03
[#57]: https://github.com/studiometa/foehn-framework/pull/57
[4f8bfc4]: https://github.com/studiometa/foehn-framework/commit/4f8bfc4
[#58]: https://github.com/studiometa/foehn-framework/pull/58
[0.2.1]: https://github.com/studiometa/foehn-framework/releases/tag/0.2.1

## [0.2.0] - 2026-02-05

### Added

- Add bundled Mago config for theme conventions enforcement ([cbeb0d9], [#52])
- Add enhanced CLI scaffolding commands with `--dry-run` support ([ca3fb53], [#51])
- Add `#[AsImageSize]` attribute for declarative image size registration with auto theme support ([d2eb7b6], [#47])
- Add `#[AsAcfOptionsPage]` attribute for ACF options pages with auto-discovery and `AcfOptionsService` helper ([ab97f93], [#49])
- Add `#[AsAcfFieldGroup]` attribute for non-block ACF field groups with simplified location syntax ([01bdd55], [#48])
- Add `#[AsMenu]` attribute for declarative navigation menu registration with auto-context injection ([c6dcd19], [#46])
- Add theme conventions documentation with directory structure, naming rules, and migration guide ([bef4275], [#43])
- Add `DisableBlockStyles` cleanup hook to dequeue Gutenberg block styles ([29747e3], [#44])
- Add built-in ACF field fragments for reusable field groups ([b64002d], [#45]):
  - `ButtonLinkBuilder`: link with style/size options
  - `ResponsiveImageBuilder`: desktop/mobile image variants
  - `SpacingBuilder`: padding top/bottom controls
  - `BackgroundBuilder`: color, image, and overlay background

### Changed

- **BREAKING:** Rename ViewComposer to ContextProvider ([70164d6], [#50])
  - `#[AsViewComposer]` → `#[AsContextProvider]`
  - `ViewComposerInterface` → `ContextProviderInterface`
  - `compose()` method → `provide()` method
  - `ViewComposerRegistry` → `ContextProviderRegistry`
  - `ViewComposerDiscovery` → `ContextProviderDiscovery`
  - `make:view-composer` CLI → `make:context-provider`

[cbeb0d9]: https://github.com/studiometa/foehn-framework/commit/cbeb0d9
[#52]: https://github.com/studiometa/foehn-framework/pull/52
[ca3fb53]: https://github.com/studiometa/foehn-framework/commit/ca3fb53
[#51]: https://github.com/studiometa/foehn-framework/pull/51
[70164d6]: https://github.com/studiometa/foehn-framework/commit/70164d6
[#50]: https://github.com/studiometa/foehn-framework/pull/50
[d2eb7b6]: https://github.com/studiometa/foehn-framework/commit/d2eb7b6
[#47]: https://github.com/studiometa/foehn-framework/pull/47
[ab97f93]: https://github.com/studiometa/foehn-framework/commit/ab97f93
[#49]: https://github.com/studiometa/foehn-framework/pull/49
[01bdd55]: https://github.com/studiometa/foehn-framework/commit/01bdd55
[#48]: https://github.com/studiometa/foehn-framework/pull/48
[c6dcd19]: https://github.com/studiometa/foehn-framework/commit/c6dcd19
[#46]: https://github.com/studiometa/foehn-framework/pull/46
[bef4275]: https://github.com/studiometa/foehn-framework/commit/bef4275
[#43]: https://github.com/studiometa/foehn-framework/pull/43
[29747e3]: https://github.com/studiometa/foehn-framework/commit/29747e3
[#44]: https://github.com/studiometa/foehn-framework/pull/44
[b64002d]: https://github.com/studiometa/foehn-framework/commit/b64002d
[#45]: https://github.com/studiometa/foehn-framework/pull/45
[0.2.0]: https://github.com/studiometa/foehn-framework/releases/tag/0.2.0

## [0.1.0] - 2026-02-04

### Changed

- REST routes without explicit permission now require `edit_posts` capability instead of just authentication ([2d95397], [#32])

### Added

- Add `debug` config option for logging discovery failures via `trigger_error()` ([72ab351], [#31])
- Add `ValidatesFields` trait for optional ACF block field validation ([f4854d1], [#24])
- Add `rest_default_capability` config option to customize default REST route permission ([2d95397], [#32])
- Add `discovery:warm` CLI command to pre-warm discovery cache during deployment ([a2cab24], [#30])
- Add security documentation for shortcode output escaping with comprehensive XSS prevention guide ([ab0445b], [#29])
- Transform ACF block fields via Timber's ACF integration ([3654df6], [!19]):
  - Transforms raw ACF values (image IDs, post IDs) to Timber objects
  - Supports: image, gallery, file, post_object, relationship, taxonomy, user, date_picker
  - Handles nested fields recursively (repeater, flexible_content, group)
  - New `acf_transform_fields` config option (default: true) to enable/disable
- Add `make:controller` command to scaffold template controllers ([aa08615], [#20])
- Add `make:hooks` command to scaffold hook classes ([aa08615], [#20])
- Add `--fields` flag to `make:acf-block` for auto-generating ACF fields ([aa08615], [#20])
- Add `VideoEmbed` helper and Twig extension for YouTube/Vimeo URL transformation ([3b34300], [#18])
- Add opt-in reusable hook classes for common WordPress patterns ([ff3b2b3], [#13]):
  - Cleanup: `CleanHeadTags`, `CleanContent`, `CleanImageSizes`, `DisableEmoji`, `DisableFeeds`, `DisableOembed`, `DisableGlobalStyles`
  - Security: `SecurityHeaders`, `DisableVersionDisclosure`, `DisableXmlRpc`, `DisableFileEditor`, `RestApiAuth`
  - GDPR: `YouTubeNoCookieHooks`
- Add `hooks` config option in `Kernel::boot()` to activate opt-in hook classes ([ff3b2b3], [#13])
- Add `#[AsTimberModel]` attribute for Timber class map registration without post type/taxonomy registration ([c3ebb04], [#11])
- Auto-initialize Timber in Kernel bootstrap with `timber_templates_dir` config option ([c3bf7df], [#12])
- Add `hierarchical`, `menuPosition`, `labels`, `rewrite` (array|false|null) to `#[AsPostType]` ([b544790], [#7])
- Add `labels`, `rewrite` (array|false|null) to `#[AsTaxonomy]` ([b544790], [#7])
- Add WordPress function stubs for unit testing `apply()` code paths ([812aa6a], [#7])
- Add `discover()` and `apply()` tests for all 11 discovery classes — 359 tests, 1067 assertions ([d7cbe4c], [#7])
- Add discovery cache for production performance ([ffc7536], [#2])
- Add VitePress documentation with guides and API reference ([f69a8b9], [#3])
- Document `#[AsTimberModel]`, `timber_templates_dir`, `hooks` config, and built-in hooks ([a7bde4e], [!17])
- Document `VideoEmbed` helper, ACF field transformation, and `make:controller`/`make:hooks` CLI commands ([3b34300], [!21])
- Add GitHub Pages deployment workflow ([e1178b9], [#3])

### Changed

- Decouple discoveries from Tempest's `Discovery` interface, replace with `WpDiscovery` + `IsWpDiscovery` ([748aace], [#7])
- Rewrite `DiscoveryRunner` to own the full lifecycle: class scanning via Composer PSR-4, phased `apply()` at correct WP hooks ([509febf], [#7])
- Tempest is now used only for the DI container, not for discovery ([509febf], [#7])

### Fixed

- Fix discovery system conflicts with Tempest lifecycle — double discovery, incorrect timing, uninitialized properties ([748aace], [#7])
- Fix root path passed to Tempest causing "Could not locate composer.json" error ([26cb117], [#5])

[c3ebb04]: https://github.com/studiometa/foehn-framework/commit/c3ebb04
[c3bf7df]: https://github.com/studiometa/foehn-framework/commit/c3bf7df
[748aace]: https://github.com/studiometa/foehn-framework/commit/748aace
[26cb117]: https://github.com/studiometa/foehn-framework/commit/26cb117
[509febf]: https://github.com/studiometa/foehn-framework/commit/509febf
[b544790]: https://github.com/studiometa/foehn-framework/commit/b544790
[812aa6a]: https://github.com/studiometa/foehn-framework/commit/812aa6a
[d7cbe4c]: https://github.com/studiometa/foehn-framework/commit/d7cbe4c
[ffc7536]: https://github.com/studiometa/foehn-framework/commit/ffc7536
[f69a8b9]: https://github.com/studiometa/foehn-framework/commit/f69a8b9
[e1178b9]: https://github.com/studiometa/foehn-framework/commit/e1178b9
[#2]: https://github.com/studiometa/foehn-framework/pull/2
[#3]: https://github.com/studiometa/foehn-framework/pull/3
[#5]: https://github.com/studiometa/foehn-framework/pull/5
[#7]: https://github.com/studiometa/foehn-framework/pull/7
[#11]: https://github.com/studiometa/foehn-framework/pull/11
[#12]: https://github.com/studiometa/foehn-framework/pull/12
[#13]: https://github.com/studiometa/foehn-framework/pull/13
[#18]: https://github.com/studiometa/foehn-framework/pull/18
[#20]: https://github.com/studiometa/foehn-framework/pull/20
[!19]: https://github.com/studiometa/foehn-framework/pull/19
[ff3b2b3]: https://github.com/studiometa/foehn-framework/commit/ff3b2b3
[3654df6]: https://github.com/studiometa/foehn-framework/commit/3654df6
[3b34300]: https://github.com/studiometa/foehn-framework/commit/3b34300
[aa08615]: https://github.com/studiometa/foehn-framework/commit/aa08615
[aa08615]: https://github.com/studiometa/foehn-framework/commit/aa08615
[aa08615]: https://github.com/studiometa/foehn-framework/commit/aa08615
[a7bde4e]: https://github.com/studiometa/foehn-framework/commit/a7bde4e
[!17]: https://github.com/studiometa/foehn-framework/pull/17
[!21]: https://github.com/studiometa/foehn-framework/pull/21
[3b34300]: https://github.com/studiometa/foehn-framework/commit/3b34300
[ab0445b]: https://github.com/studiometa/foehn-framework/commit/ab0445b
[#29]: https://github.com/studiometa/foehn-framework/pull/29
[a2cab24]: https://github.com/studiometa/foehn-framework/commit/a2cab24
[#30]: https://github.com/studiometa/foehn-framework/pull/30
[2d95397]: https://github.com/studiometa/foehn-framework/commit/2d95397
[2d95397]: https://github.com/studiometa/foehn-framework/commit/2d95397
[#32]: https://github.com/studiometa/foehn-framework/pull/32
[f4854d1]: https://github.com/studiometa/foehn-framework/commit/f4854d1
[#24]: https://github.com/studiometa/foehn-framework/pull/33
[72ab351]: https://github.com/studiometa/foehn-framework/commit/72ab351
[#31]: https://github.com/studiometa/foehn-framework/pull/31
[0.1.0]: https://github.com/studiometa/foehn-framework/releases/tag/0.1.0
[#85]: https://github.com/studiometa/foehn-framework/pull/85
[df9c428]: https://github.com/studiometa/foehn-framework/commit/df9c428
[#86]: https://github.com/studiometa/foehn-framework/pull/86
