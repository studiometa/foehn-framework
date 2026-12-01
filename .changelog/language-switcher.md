### Fixed

- `languages()` links each language to the same page in that language on the pages that are not a post or a term: a post type archive, a date or author archive, the search and the posts page. Before, these pages linked to the home page of the language.

### Changed

- The `Multilingual` contract has `switcher()`, which gives the language switcher of the current request. `languages()` gives its items. Polylang implements it with `pll_the_languages()`.
- `Multilingual::url()` takes only a language and gives its home page. A project that called `url($language, $object)` must use `translations()` and the permalink of the translation.
- The headers of the demo and of the starter show the current language and the languages that translate the page. They show no switcher when only the current language is left.
