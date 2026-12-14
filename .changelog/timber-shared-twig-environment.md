### Added

- `TimberConfig(shareTwigEnvironment: true)` makes Timber build one Twig environment and reuse it for each render of the request, through the `timber/twig/environment/shared` filter of Timber 2.6. With Timber 2.5, the option has no effect. Each render after the first saves the cost of building an environment, about 0.5 ms. Timber then reads the `timber/twig*` and `timber/loader/twig` hooks only once, so register them before the first render, and add template paths with `timber/locations` or `timber/loader/loader`, not with `addPath()` in `timber/twig`. The default is `false`. See [TimberConfig](https://studiometa.github.io/foehn-framework/api/timber-config#shared-twig-environment).

### Changed

- `StudiometaUi` adds the `@ui` and `@svg` namespaces on the `timber/loader/loader` filter, so they work with the shared Twig environment, and `Timber::compile('@ui/…')` finds the template. A project that overrides a component with `prependPath()` in `timber/twig` must move this call to `timber/loader/loader` at a later priority (see the docblock of `StudiometaUi`).
