### Fixed

- The `/_image/` URLs of `GlideTransformer` no longer get the language of WPML or Polylang (`/en/_image/…`), which returned 404 on the pages in a language that is not the default. With a domain or a subdomain for each language, the URL keeps the host of the page. A project that added an nginx rewrite from `/<lang>/_image/` to `/_image/` can remove it.
