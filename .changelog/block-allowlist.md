### Added

- `AllowedBlocksConfig` (`app/allowed-blocks.config.php`) sets the blocks that the editor offers: one list for all posts (`blocks`), one for each post type (`postTypes`) and one for each page template (`templates`, the file without `.php`). The most specific list replaces the others. An entry is a block name or a pattern with `*`, such as `acf/*`. Føhn applies the lists with the `allowed_block_types_all` filter, so a project no longer writes this filter by hand
