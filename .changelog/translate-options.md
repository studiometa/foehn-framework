### Added

- `wp foehn-translate options` translates the strings of Polylang (the site title, the tagline, the strings of themes and plugins and the options of `wpml-config.xml`) and the translatable settings of Føhn.
- A string that has a translation is never changed, a setting that a person changed is never overwritten, and a setting that Føhn translated is translated again when its source changed.
- `wp foehn-translate run` translates the options after the terms, and `wp foehn-translate status` counts them.
- `Settings::translatable()`, `Settings::source()` and `Settings::store()` list, read and write the translatable settings without the names of their options.
