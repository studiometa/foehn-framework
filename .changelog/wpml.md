### Added

- A WPML adapter for the `Multilingual` contract, `Studiometa\Foehn\Integrations\Wpml\Wpml`: when WPML is active and its setup is done, `multilingual()` gives it, and the language switcher (`languages()` in Twig and PHP), the purge of the translations of a post, the translatable settings, the search indexes and the place locator work with WPML as with Polylang, with no change in the templates
- `Multilingual::queryLanguage()` gives the `lang` query argument for a language or for every language (`''` for Polylang, `all` for WPML), and `Multilingual::inLanguage()` runs a callback in a language

### Changed

- **Breaking:** a class that implements `Studiometa\Foehn\Contracts\Multilingual` must also implement `queryLanguage()` and `inLanguage()`
- The Polylang guide is now the Multilingual guide (`/guide/multilingual`), for Polylang and WPML. `/guide/polylang` links to its sections
