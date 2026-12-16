### Added

- `wp foehn-translate content` translates the title, the excerpt and the blocks of the published posts into a draft for each language of `TranslationConfig`, with Polylang. It translates the `text`, `textarea` and `richtext` attributes of Føhn blocks, and the text and the image `alt` of the core paragraph, heading, list, quote, button and image blocks. Other blocks are copied as they are.
- A translation that Føhn wrote is updated when its source changes, and never when a person edited it. `wp foehn-translate status` shows the number of posts that are untranslated, translated, outdated or edited for each language, and the outdated ids.
- `wp foehn-translate run` translates the strings and the content within a time budget (`--time-limit`), one run at a time. A daily `#[AsCron]` job does the same for a few seconds when `TranslationConfig` has `cron: true`.
- `TranslationConfig` has `postStatus` (default `draft`), `cron` (default `false`) and `cronTimeBudget` (default `20`).
