### Added

- `TextDomain` also loads `<domain>-<locale>.l10n.php` files, from `WP_LANG_DIR/plugins/` first and then from the package.
- `Multilingual::allTranslations()` gives the translations of a post or a term whatever their status. `translations()` still gives the published ones. A project that implements `Multilingual` itself must add the method.
- The `MultilingualWriter` contract and the `multilingualWriter()` helper set the language of a post or a term and link translations. Only Polylang implements it.
- Block attributes with the `text`, `textarea` or `richtext` control are translatable. Set `'translatable' => false` to opt out. `BlockAttributeSchema::translatableAttributes()` lists them.
