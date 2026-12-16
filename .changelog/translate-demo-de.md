### Added

- The demo has German as a third language. `studiometa/foehn-translate` and `studiometa/foehn-bergamot` translate it by machine (strings, terms, posts with their fields, menus and settings) and publish it at once. Each German page has a notice, and French stays the translation of a person.
- The migration `AddGermanLanguage` of the demo adds the German language to a site that has English and French, and changes no content.
- `database/restore.sh` of the demo translates the site into German after the restore. `--no-translate` skips it.
- The deploy script of the demo runs `wp foehn-translate run`, and a failed translation does not fail the deploy.
- The CI job of the demo translates the site and tests the German pages with `tests/smoke/german.sh`.

### Fixed

- `wp foehn-translate run` and the daily job translate the post types that the multilingual plugin translates, also when they are not public. The media are not translated.
- A plural written as the Twig filter `value|plural('%d series', '%d series')` is in the `.l10n.php` file of the strings, also when its singular and its plural are the same text.
- The demo translates a new French string by machine when its `fr_FR.mo` file does not have it.
