### Added

- `#[AsAdminColumn]` adds a column to the admin list of a post type. The column shows a meta value or the HTML of a method, and can sort the list by the meta value or through a method. A post with no value stays in the sorted list.
- `#[AsAdminFilter]` adds a dropdown above the admin list of a post type. The selected value filters the list by a meta key or through a method. A value that is not one of the options filters nothing.
