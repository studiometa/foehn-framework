### Fixed

- `studiometa/foehn-translate` keeps a tag whole when a quoted attribute holds a `>`, so the French typography never changes an attribute.
- `studiometa/foehn-translate` translates the HTML of freeform blocks (HTML outside the block comments).
- `studiometa/foehn-translate` decodes HTML entities such as `&#8217;` and `&nbsp;` before the engine reads a text, so they no longer break the translation.

### Added

- `studiometa/foehn-translate` applies French typography to the translations of the strings and the content: a no-break space before `;`, `!`, `?` and `:`, and inside `« »`.
