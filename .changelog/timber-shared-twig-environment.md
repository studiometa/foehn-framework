### Added

- `TimberConfig(shareTwigEnvironment: true)` makes Timber build one Twig environment and reuse it for each render of the request, through the `timber/twig/environment/shared` filter of Timber 2.6. A render takes about a third of the time. Timber then reads the `timber/twig*`, `timber/loader/twig` and `timber/locations` hooks only once, so register them before the first render. The default is `false`. See [TimberConfig](https://studiometa.github.io/foehn-framework/api/timber-config#shared-twig-environment).

### Dependencies

- `studiometa/foehn` requires `timber/timber` `^2.6`.
