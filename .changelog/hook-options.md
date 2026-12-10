### Added

- `FoehnConfig::hooks` takes a configured instance of a hook class next to the class names, for example `new GenericLoginErrors(message: '...')`. The class name keeps the default options. An instance works with the production discovery cache, and a change to its options needs no `wp foehn discovery:clear`.
- Options on the built-in hooks: `CleanHeadTags` (`tags`, with the `CleanHeadTags::EXTENDED` preset that also removes the generator tag, the feed links, the emoji script, the oEmbed discovery links and the resource hints), `GenericLoginErrors` (`message`), `CleanImageSizes` (`keep`), `DisableBlockStyles` (`handles`) and `YouTubeNoCookieHooks` (`onlyIframes`). A wrong option throws an `InvalidArgumentException`.
