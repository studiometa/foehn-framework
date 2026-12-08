### Added

- A Rector set for the renames of each release that has them, in `vendor/studiometa/foehn/rector/<version>.php`. It uses only the built-in rules of Rector. Install `rector/rector` as a dev dependency of the project, and run `vendor/bin/rector process --config=vendor/studiometa/foehn/rector/0.14.0.php theme/` after the update. A breaking entry says when the set of its version applies it. See [Manual Installation](https://studiometa.github.io/foehn-framework/guide/installation).
