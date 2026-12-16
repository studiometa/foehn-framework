### Added

- New package `studiometa/foehn-translate`: the `Translator` contract with a `bergamot` and a `fake` driver, a translation memory in `WP_LANG_DIR/foehn-translate/`, and `TranslationConfig` (`app/translation.config.php`) with the source language and the locale of each language to translate into.
- `wp foehn-translate strings` translates the strings of the theme (PHP and Twig) that no human translation covers, checks that the placeholders and the HTML tags are kept, and writes `WP_LANG_DIR/themes/<domain>-<locale>.l10n.php`. `--from-memory` calls no engine, for a deploy.
