### Added

- `#[AsBlockStyle]` registers a block style with `register_block_style()`, for core blocks and theme blocks: `#[AsBlockStyle(block: 'core/image', name: 'polaroid', label: 'Polaroid')]`. The attribute takes one block name or a list, and an optional `inlineStyle`, `styleHandle` or `styleData`.
- `#[AsBlockVariation]` registers a block variation on the server, through the `get_block_type_variations` filter, so it needs no editor JavaScript: `#[AsBlockVariation(block: 'core/group', name: 'card', title: 'Card', attributes: ['className' => 'card'])]`. `isActive` takes attribute names.
