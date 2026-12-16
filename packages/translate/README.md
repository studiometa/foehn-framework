# studiometa/foehn-translate

Machine translation for [Føhn](https://github.com/studiometa/foehn-framework), on the server. It translates the strings of a theme with a local engine ([Bergamot](https://github.com/studiometa/foehn-framework/tree/main/packages/bergamot)), and keeps each translation in a translation memory. No text leaves the server.

See the [documentation](https://studiometa.github.io/foehn-framework/guide/translate).

> **Note**
> This package is part of the [Føhn Framework](https://github.com/studiometa/foehn-framework) monorepo.
> Please report issues and submit pull requests in the [main repository](https://github.com/studiometa/foehn-framework).

## Installation

```bash
composer require studiometa/foehn-translate studiometa/foehn-bergamot
```

`studiometa/foehn-translate` requires the exact same version of `studiometa/foehn`. Upgrade the packages together. `studiometa/foehn-bergamot` is optional: the `bergamot` driver needs it.

Add `Studiometa\Foehn\Translate\Hooks\TranslateHooks` to `FoehnConfig::$hooks`, then run `wp foehn discovery:clear`. It holds every WordPress hook of the package: without it, Polylang copies the meta of Føhn to the translations, and the review tools of the admin do not run.

## What it provides

- The `Translator` contract, with the `bergamot` driver and a `fake` driver for tests.
- `TranslationConfig`: the source language, and the locale, the engine pair and the driver of each language.
- A translation memory in files, in `WP_LANG_DIR/foehn-translate/`.
- `wp foehn-translate strings`: translate the strings of the theme that no human translation covers, and write `WP_LANG_DIR/themes/<domain>-<locale>.l10n.php`.
- `wp foehn-translate terms`, `content`, `menus`, `status` and `run`: translate the terms, the posts and the navigation menus with Polylang (the posts into drafts), show what is outdated, and do all of it within a time budget. A daily job does the same for a few seconds.
