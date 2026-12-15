# Bergamot

`studiometa/foehn-bergamot` runs a translation engine on your server. The engine is [Bergamot](https://github.com/mozilla/translations), the engine of Firefox Translations. It is fast on a CPU, it needs no API key, and no text leaves the server. The package has two parts: a Composer plugin that downloads the engine and its models, and a PHP class that runs them.

The package is the engine only. It does not translate the strings or the content of a site by itself.

## Installation

```bash
composer require studiometa/foehn-bergamot
```

Composer asks you to allow the plugin. Allow it, and list the language pairs that you need:

```json
{
  "config": {
    "allow-plugins": {
      "studiometa/foehn-bergamot": true
    }
  },
  "extra": {
    "foehn-bergamot": {
      "languages": ["en-fr", "fr-en"]
    }
  }
}
```

A pair is `<source>-<target>`, in lowercase language codes. Each direction is its own pair: `en-fr` does not translate from French. The pairs that the package pins are `en-fr`, `fr-en`, `en-de`, `de-en`, `en-es`, `es-en`, `en-it` and `it-en`. Each pair is about 36 MB.

## What the plugin downloads

The plugin runs on `composer install` and `composer update`. It does nothing when `extra.foehn-bergamot.languages` is missing or empty.

| What                           | Where                                                       | From                                                                |
| ------------------------------ | ----------------------------------------------------------- | ------------------------------------------------------------------- |
| The binary `foehn-bergamot`    | `vendor/studiometa/foehn-bergamot/bin/`                     | A GitHub release of the monorepo, named `bergamot-engine-<n>`.      |
| `LICENSE-MPL` and `NOTICE`     | `vendor/studiometa/foehn-bergamot/bin/`                     | The package.                                                        |
| The model files of each pair   | `vendor/studiometa/foehn-bergamot/models/<pair>/`           | The Mozilla Remote Settings CDN (collection `translations-models`). |
| The configuration of each pair | `vendor/studiometa/foehn-bergamot/models/<pair>/config.yml` | Written by the plugin, with absolute paths.                         |

The binary exists for Linux on x86_64 and on arm64. It is fully static, so it runs on Alpine (the Føhn runtime image), Debian, Ubuntu and ddev. On macOS or Windows the plugin writes a warning and downloads nothing.

The file `engine.lock.json` of the package pins the engine release, the SHA-256 of each binary and the identifier, location, SHA-256 and size of each model file. The plugin checks the SHA-256 of each download. It writes the file, and makes the binary executable, only when the hash matches. A file that is already in place with the right hash is not downloaded again. Downloads go through the cache of Composer.

The plugin never fails an install. When the engine is not released yet, when the platform has no binary, when a pair is not pinned or when a download fails, it writes a warning and goes on. The runner then says that the engine is not available.

::: warning
The `vendor/` folder holds the models. Build the image or the release with `composer install` so each deploy has them, and do not commit `vendor/`.
:::

## Translating from PHP

```php
use Studiometa\Foehn\Bergamot\Bergamot;
use Studiometa\Foehn\Bergamot\Format;

$bergamot = new Bergamot();

if ($bergamot->available('en-fr')) {
    $translations = $bergamot->translate('en-fr', ['Hello', '<p>Our <strong>knives</strong></p>'], [Format::Text, Format::Html]);
}
```

- `translate()` takes a list of texts and gives the list of translations, in the same order. One call starts the engine once. Send a batch, not one text for each call.
- The format is `Format::Text` or `Format::Html`. Give one format for all texts, or a list with one format for each text. HTML keeps its tags and its block comments. Inline tags can move a little, and `alt` attributes are not translated.
- `available($pair)` is true when `proc_open()` is enabled, the binary is executable and the models of the pair are installed. `unavailableReason($pair)` says why it is not.
- `translate()` throws `UnavailableException` when the engine cannot run. It throws `TranslationException` when the engine fails, when it takes more than the timeout (60 seconds for the batch, set with the `timeout` argument), or when its output does not match the input. Both extend `BergamotException`.

The engine uses one CPU core and about 185 MB of memory. It needs `proc_open()`: hosts that disable it cannot run the engine.

## Licence

The package is released under the GNU General Public License v3.0 or later. The binary is built from the sources of [mozilla/translations](https://github.com/mozilla/translations), under the Mozilla Public License 2.0. The plugin copies the licence text (`LICENSE-MPL`) and a `NOTICE` with the link to the exact source next to the binary. The small command-line program that wraps the engine and the build scripts are in the [monorepo](https://github.com/studiometa/foehn-framework/tree/main/packages/bergamot/engine).

## Release of the engine

The binaries are built by the `bergamot-engine` workflow of the monorepo, in Alpine containers, on pull requests that change `packages/bergamot/engine/`. A manual run of the workflow builds both binaries, publishes the release `bergamot-engine-<n>` and opens a pull request that pins the tag and the hashes in `engine.lock.json`. These tags are not versions of the packages: the release workflow ignores them.
