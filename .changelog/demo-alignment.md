### Added

- The demo is in French as well as in English: every page, project, journal post, testimonial and venue, and the series, tags, types and regions, have a French translation under `/fr/` that Polylang links to the English one. Each language has its own header, footer and legal menus.
- The theme strings of the demo use the `demo-theme` text domain, with a French translation in `theme/languages/`. `theme/languages/update.sh` extracts the strings of the PHP classes and of the Twig templates.

### Changed

- The venue locator of the demo has the design of the projects index: the count and the list and map switch in the masthead, the filters of the projects index, one row per venue, the pagination of the theme, and a full-width map.
- The demo route `/wp-json/demo/v1/projects` and `wp app projects:stats` list the projects of one language: the default language, or the one of `?lang=` for the route.

### Fixed

- The FAQ of the demo opens again: the demo renders it with the `Disclosure` template of `studiometa/ui` 2.0, the release of its JavaScript. A project that uses `@studiometa/ui` 2.0 in JavaScript must also require `studiometa/ui` 2.0 in Composer.
