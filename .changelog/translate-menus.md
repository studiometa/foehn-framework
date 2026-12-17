### Added

- `wp foehn-translate menus` translates the navigation menu of each theme location with Polylang, with the structure of the source menu: the items point to the translated posts and terms, an item with no published translation is left out, and the texts and the custom links are translated (a link to the home page keeps its query and its fragment).
- A menu that a person made or changed is never overwritten. Føhn stores digests on the menu that it wrote, and builds it again only when the source menu changed.
- `wp foehn-translate run` translates the menus after the content, and `wp foehn-translate status` shows the menus by location and language.
- `MultilingualWriter` has the methods `menu()`, `setMenu()` and `urlIn()`, that the Polylang adapter implements.
