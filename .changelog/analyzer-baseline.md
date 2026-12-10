### Fixed

- Video embeds ignore a YouTube `t` parameter that is not a string, such as `?t[]=120`, and no longer throw a `TypeError`.
- Search documents skip the terms of a taxonomy that WordPress returns as a `WP_Error`.
- Place search no longer fails when `WP_Query::$posts` is `null`.
- The starter menus seeder and archive controller check the values that they read from WordPress.
