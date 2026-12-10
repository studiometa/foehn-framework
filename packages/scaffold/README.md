# Foehn Scaffold

Composer plugin that keeps the project files that packages ship up to date, for [Føhn](https://github.com/studiometa/foehn-framework) projects.

> **Note**
> This package is part of the [Føhn Framework](https://github.com/studiometa/foehn-framework) monorepo.
> Please report issues and submit pull requests in the [main repository](https://github.com/studiometa/foehn-framework).

## What it does

A package declares files in `extra.foehn-scaffold` of its `composer.json`. On each `composer install` and `composer update`, the plugin writes them into the project. Each file has a mode:

- `managed`: the package owns the file. Each run writes it again, with `config/scaffold/<path>.prepend` and `config/scaffold/<path>.append` of the project.
- `seed`: the project owns the file. The plugin writes it once, when it does not exist.
- `merge`: both own the file. On an update, the plugin merges the change of the package into the file of the project with `git merge-file`.

A package can also declare migrations by version, PHP scripts or Rector sets, that run once on the update that crosses their version.

A package that requires another package is a higher layer: its file replaces the file of the lower layer. A conflict stops the run, and the plugin writes no file.

The plugin uses only the packages named `studiometa/foehn-*` and the packages that the root `composer.json` lists in `extra.foehn-scaffold.allowed-packages`. It skips the other packages, with a warning.

## Installation

```bash
composer require studiometa/foehn-scaffold
```

## Usage

```json
{
  "extra": {
    "foehn-scaffold": {
      "files": {
        "nginx/foehn.conf": "scaffold/nginx/foehn.conf",
        "mago.toml": { "source": "scaffold/mago.toml", "mode": "merge" }
      }
    }
  }
}
```

```bash
composer foehn:scaffold             # write the files
composer foehn:scaffold --check     # exit with 1 when a file is not in the expected state
composer foehn:scaffold --conflicts # write the conflict markers, to resolve them by hand
composer foehn:scaffold --from-lock # apply the update since the composer.lock of HEAD, after composer update --no-plugins
```

The [Scaffold](https://studiometa.github.io/foehn-framework/guide/scaffold) guide gives the modes, the layers, the project configuration and the merge.

## License

MIT
