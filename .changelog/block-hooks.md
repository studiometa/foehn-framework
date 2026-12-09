### Added

- A `blockHooks` argument on `#[AsBlock]`. WordPress inserts the block before, after or inside each anchor block, in templates, template parts, patterns, navigation menus and post content: `blockHooks: ['core/post-content' => 'after']`. Føhn gives it to `register_block_type()` as `block_hooks`, and `BlockJsonGenerator` writes it as `blockHooks`.
