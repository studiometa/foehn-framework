### Added

- `wp foehn-translate run` and `wp foehn-translate status` take `--language`, as the other commands do. `wp foehn-translate strings` takes `--language` too, and keeps `--locale` as its old name.
- `wp foehn-translate status --review` prints one line for each item, in groups, with the edit link last. `--format=json`, `table`, `csv`, `yaml` and `count` print the items for a machine.
- A run says which strings the validation rejected, with the translation of the engine and the reason.
- The status tables have a column `unmanaged`, and the summary of a run counts "not managed by Føhn".

### Changed

- A run names each item that it wrote: `de: post 34 "About" (page) created as post 89.`

### Fixed

- `wp foehn-translate run --language=de` translates only German. Before, it translated each language of the config.
- A translation that Føhn never wrote is counted as "not managed by Føhn", not as "edited by a person".
- `--retranslate` never translates again a translation that Føhn did not write. It skips it and says so. It translates again only a translation that a person changed.
