### Fixed

- `cache:warm`, and the warm-up after a full flush, warm the pages of every language on a site with Polylang, not only the home page: the core sitemap is read over HTTP
- `cache:warm` shows a warning when the sitemap gives no URL other than the home page
