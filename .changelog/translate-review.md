### Added

- The list tables of translated post types and taxonomies have a "Translation" column with the review state of a translation of Føhn: machine, reviewed, edited, outdated, or edited and outdated.
- The list table of posts has a filter on the review state, a "Mark as reviewed" row action and bulk action, and a box in the editor. The list tables of terms have the row action.
- Add `ReviewAdmin::class` (and `ContentMeta::class`) to `FoehnConfig::hooks` to turn on the review tools of the admin.
- `wp foehn-translate status --review` lists the translations that need a person, with their ids, titles and edit links.
- `is_machine_translation(post)` and `translation_review(post)` in Twig, the test `machine_translation`, and `Reviews::isMachineTranslation()` in PHP tell a theme whether a post is a machine translation that nobody reviewed or edited.

### Changed

- A translation that was reviewed loses its review when its source changes and the next run translates it again.
