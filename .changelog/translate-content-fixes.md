### Fixed

- `studiometa/foehn-translate` translates the HTML of freeform blocks (HTML outside the block comments).
- `studiometa/foehn-translate` decodes HTML entities such as `&#8217;` and `&nbsp;` before the engine reads a text, so they no longer break the translation.

### Added

- `studiometa/foehn-translate` applies the `foehn/translate/text` filter to each translated text of the strings and the content.
