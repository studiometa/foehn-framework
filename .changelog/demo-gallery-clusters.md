### Added

- `@places/Map.twig` accepts a `cluster` value: the options of `MapboxCluster` (`clustersPaint`, `clusterCountLayout`, `unclusteredPointPaint`, `clusterRadius` and the others), written as `data-option-*` attributes. Without it, the map keeps the defaults of `@studiometa/ui-mapbox`.

### Changed

- Demo: the venue map draws its clusters and places in the style of the site, ink on white with a hairline edge, and not as large black discs.

### Fixed

- Demo: a project page no longer scrolls sideways on a 320 px screen. The gallery is one column below 48rem.
