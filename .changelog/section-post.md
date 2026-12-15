### Added

- A section request accepts `POST`, so a form can post to its own section and `Fetch` replaces the form with the result: `POST /contact/?foehn_sections=contact-form` runs the same controller and page template as `POST /contact/`. Before the controller runs, Føhn answers `403` to a `POST` from another origin (`Sec-Fetch-Site`, else `Origin` against the `Host` of the request), so the form needs no nonce and the page stays in the page cache
