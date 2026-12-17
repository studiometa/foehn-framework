### Added

- A person fixes a machine translation, and the translation memory learns from the fix. The memory has human entries (driver `human`) that win over the machine entries, and a machine driver never replaces them. The file format does not change.
- A run, `wp foehn-translate` or the daily job, reads the translations of posts, terms, menus, Polylang strings and settings that a person changed. It pairs the source and the translation by segment, and stores each fix as a human entry. It learns nothing from a field whose structure is not the one of the source, and says so.
- "Mark as reviewed" stores the approved segments as human entries. A save in the admin of a translation that a person changed does the same.
- `wp foehn-translate content --ids=<ids> --retranslate` and `terms --ids=<ids> --retranslate` translate again an edited post or term with its current source. The segments that did not change keep the text of the person. The new translation is a machine translation to review.
- `wp foehn-translate terms` has a `--ids` option.
- `wp foehn-translate status --review` prints the `--retranslate` command for the posts and terms that a person changed and whose source changed since.
