### Changed

- A post of type `post` now gets the template name `single-post`, between `single-post-{slug}` and `single`, as in the WordPress hierarchy. A controller that claims `single-post` now renders posts, and `wp foehn inspect` gives it a test URL. A project with no `single-post` controller still renders `single`. A controller that claims `single-*` still gets posts first, through `single-post-{slug}`. The `SingleController` of the starter already renders a `pages/single-post` view when it exists, so its views do not change.
