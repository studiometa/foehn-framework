### Added

- `studiometa/foehn` and `studiometa/foehn-places` ship a French translation of their strings, in `languages/`, and load it in the locale of the request. With Polylang, a French page shows the lazy section placeholder, the login error and the place locator in French. A project that translated these strings with the `gettext` filter can remove that code.
- `Studiometa\Foehn\Translations\TextDomain` loads the `.mo` file of a Composer package with `load_textdomain()`, on `init` and again on `change_locale`. A project can replace this file: when `WP_LANG_DIR/plugins/<domain>-<locale>.mo` is readable, `TextDomain` loads it, and not the file of the package.
- `scripts/translations.sh` writes the `.pot` file of each package from its PHP classes and Twig templates, and updates its `.po` and `.mo` files. It runs in Docker.

### Changed

- The templates of the starter print English texts with the `starter-theme` text domain, and the starter ships their French translation in `theme/languages/fr_FR.mo`. `ThemeHooks` loads it with `load_theme_textdomain()`. Before, the templates printed French texts in each language. `theme/languages/update.sh` writes `starter-theme.pot` and updates the `.po` and `.mo` files.
- The menu locations of the starter have English descriptions: "Primary menu", "Footer menu" and "Legal menu".
- The lazy section placeholder uses the `foehn` text domain for "Loading…" and "Unable to load this section.".
- The place count of `Summary.twig` uses `_n()` with `%d place` and `%d places`. A project that translated `1 place` or `%d places` must translate the new strings.
- `PlacesView::distance()` translates its units and uses the decimal separator of the locale: `2,4 km` in French.

### Fixed

- The header of the demo fits a screen 320 to 430 px wide: the logo and the languages are on the first row, the menu wraps on the second, and the search takes the full width of the third. The rows of the projects index put the place and the year under the title on a small screen. The pages no longer scroll sideways.
