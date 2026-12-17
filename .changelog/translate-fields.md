### Added

- `studiometa/foehn-translate` gives a machine translation what Polylang copies when a person adds one: the terms that have a translation, the post format, the featured image, the page template, the menu order, the date and the meta that Polylang copies.
- `studiometa/foehn-translate` translates the post meta that `wpml-config.xml` marks `action="translate"` (with sub keys and the `json` encoding), and the ACF fields with `wpml_cf_preferences` set to 2.
- `studiometa/foehn-translate` includes each translatable field in the digests of a translation, also an empty or unchanged one, so a person who edits one of them makes the translation "edited".
- `TranslationConfig` accepts `postStatus: 'publish'`.
- `MultilingualWriter` has a `copyPost()` method, that the Polylang adapter implements.
