### Added

- The filter `foehn/translate/title` keeps the title of a source post in its translations when it returns `false`, for a title that is a name or the original title of a work.
- `TranslationConfig::$textDomains` names the text domains that `wp foehn-translate strings` and `run` translate, for a theme whose strings are not in its own text domain.
- `wp foehn-translate strings` warns when the filter `translation_file_format` asks for `.mo` files for a text domain: WordPress then does not read the files of the command.

### Fixed

- A text where the engine cut a `<strong>`, an `<em>` or another tag of emphasis in two is translated. It stayed in the source language.

- A color code, a URL or an email address that is a whole text, like the description of a term used as its color, is no longer given to the engine, which could damage it.
- A translation made with Polylang gets the terms of the taxonomies that are not translated. It had none of them.

- A theme string with an entity such as `&thinsp;` showed `&thinsp;` as text once translated.

- A long HTML text whose tags the engine changed stayed in the source language as a whole. It is now translated line by line and block by block, and only a piece that fails stays in the source language.
- With `postStatus: 'publish'`, a translation is never more public than its source: a translation of a draft, private or scheduled post keeps that status.
- A translation gets the password and the date of its source. A translation of a password-protected post was public, and each new translation was dated on the day of the run.
- Fixed a rewrite rule of `#[AsRewriteRule]` being a 404 under the language prefix of Polylang.
- Fixed `home_url()` of the theme and of Timber going to the default language with Polylang, when the theme is a symbolic link.
- A translation that lost all the words of its source, and kept only its placeholders, is not kept.
- An HTML text that the engine broke because of the `<span>` tags of a paste (only `data-*` or font attributes) is translated without them.
- A translated term gets the ACF references of the term meta that Polylang copies, so `get_fields()` reads them.
- A post whose ACF field groups no longer match it, for example because it has no term of their rule, kept the text of those fields in the source language. The fields that the post has a value of are translated too.
