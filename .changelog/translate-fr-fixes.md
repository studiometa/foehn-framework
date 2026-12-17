### Changed

- A custom menu link to a page of the site is left out of a translated menu when the page has no published translation, as a menu item that points to the page is. The menu has the item again when the translation is published.
- The French typography turns the apostrophe into the typographic apostrophe (U+2019), but never in `code`, `pre`, `kbd`, `samp`, `script` and `style`.

### Fixed

- The two forms of a plural string are translated with a sample number, so that they agree and none stays in the source language. A string with a rejected form stays untranslated, and a string has as many forms as the language.
- A translation that loses a placeholder gets a second try with markers in place of the placeholders, before it is rejected.
- A translation of a post gets a slug from its translated title, a draft too, and the slug ends with the language code when it is taken.
