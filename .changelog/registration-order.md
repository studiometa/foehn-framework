### Added

- `#[AsPostType]`, `#[AsTaxonomy]`, `#[AsMenu]` and `#[AsAcfOptionsPage]` take an `order` argument (`int`, default `0`). These items register by `order`, lower first, then by class name. See [Registration order](https://studiometa.github.io/foehn-framework/guide/discovery#registration-order).

### Changed

- Each discovery registers its items in a fixed order: by location, then by class name in a location. Before, the items of a location registered in the order of the filesystem, which could be different on two servers or between a request with the discovery cache and a request without it. After the update, the order of the post types, taxonomies, menu locations, options pages and other items in the admin can change. To keep an order, set `order` on these attributes.
