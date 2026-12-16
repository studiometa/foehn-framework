### Added

- `wp foehn-translate terms` translates the terms of the taxonomies that Polylang translates (name, description, parent and the term meta that `wpml-config.xml` marks `translate`) into linked terms, with the same statuses and digests as posts.
- `wp foehn-translate run` translates the terms before the content, and `wp foehn-translate status` shows the terms by taxonomy and language.
- `wp foehn-translate content` gives a translation that was written before its terms the translated terms of its source.
- `MultilingualWriter` has the methods `insertTerm()`, `copyTerm()` and `copyMissingTerms()`, that the Polylang adapter implements.
