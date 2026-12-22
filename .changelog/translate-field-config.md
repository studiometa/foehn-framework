### Added

- A field says how it is translated: `#[AsPostMeta(translation: ...)]` for post meta and term meta, and the setting `translation` for an ACF field. The modes are in the enum `TranslationMode`: `Translate`, `Copy`, `CopyOnce`, `Ignore` and `TranslateOnce`.
- `wp foehn-translate config` writes `wpml-config.xml` from these declarations, merges a hand-written `wpml-config.base.xml`, lists the fields that have no mode, and has `--check` and `--strict` for CI. The path is `TranslationConfig::$wpmlConfigFile`.
- The mode `TranslateOnce` translates a field when the translation is created, and then the translation owns it: a run does not write it again and a change of the source does not make the translation outdated.
- A repeater with the mode `Translate` mirrors its rows in each translation, and its sub fields with no mode are copied.
- A flexible content or a repeater with the mode `TranslateOnce` or `CopyOnce` is owned with all its rows, and so is each field that is copied once: a run does not write them again, whatever the mode of a sub field. Føhn copies the reference of an ACF group and the disabled layouts of an ACF Pro flexible content.
- The `ButtonLinkBuilder` fragment says how its fields are translated: the link is translated (its title), the style and the size are copied.
- The filter `foehn/translation/fields` gives the declarations of a package for meta that an attribute cannot declare.

### Changed

- Føhn reads the translated fields from these declarations first, and from Polylang (a hand-written `wpml-config.xml`) for the fields that have none.
