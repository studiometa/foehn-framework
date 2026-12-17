### Fixed

- A source text that has only digits no longer fails the translation memory with a TypeError.
- ACF field groups that a page template, a taxonomy or a post ID places are found, because the lookup of the groups gets the post ID, the status and the template of the post.
- `wp foehn-translate menus` finds the locations of a theme that registers them on `admin_init`: it reads the locations in the option `nav_menus` of Polylang and the locations that have a menu.
- A menu with only items that point to a draft is not written as an empty menu: the run warns about each item that is left out, and counts the menu as skipped.
- A menu that has the items that Føhn would write is not written again, and the run no longer says "updated" for it at each run.
- A placeholder (`{name}`, `%s`, `%1$s`) of a segment of the content is hidden from the engine from the first try, and a translation that lost one is rejected.
- The ConfigLoader and the `foehn-bergamot` runner find a package that Composer installed outside `vendor/` (a path repository), from the installed data of Composer.

### Added

- `wp foehn-translate config --check` reads the ACF registry too: the fields of a field group that no class declares are in the list of the fields that have no mode.
- A run names the texts that stay in the source language, with the reason, and `wp foehn-translate status` lists them, so that a person can write their translation.
