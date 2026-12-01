### Added

- The text search (`q`) of the place archive uses the Loupe index of `studiometa/foehn-search` when the package is installed and `place` has a search document. A typo still finds a place, and the places come in order of relevance, or nearest first with `near`. Without the package, or without a search document for `place`, the substring match stays. `foehn-places` suggests `foehn-search` and does not require it.
- `SearchQuery::idsOf()` of `studiometa/foehn-search` gives the ids of the posts of one post type that match a search, in the index of the current language, the most relevant first. `SearchIndex::ids()` takes an optional post type.
- The venue locator of the demo uses the search index: `/venues/?q=galery` finds the galleries.
