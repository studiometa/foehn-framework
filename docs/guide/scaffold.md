# Scaffold

A project gets copies of many files from the packages that it uses: the CI configuration, the test configuration, the nginx rules, the deploy script. After the first copy, a package update changes `vendor/`, but not these copies. `studiometa/foehn-scaffold` is a Composer plugin that keeps these files up to date. A package declares the files that it ships, and the plugin writes them into the project on each `composer install` and `composer update`.

A project made from the [starter](./starter-theme.md) has the plugin already: it requires the [base layers](#the-base-layers) of Føhn. In another project, install the plugin:

```bash
composer require studiometa/foehn-scaffold
```

Composer asks you to trust the plugin. You can also add it to `config.allow-plugins` of the root `composer.json`:

```json
{
  "config": {
    "allow-plugins": {
      "studiometa/foehn-scaffold": true
    }
  }
}
```

The plugin needs `git` for the `merge` mode.

## Modes

Each file has a mode. The mode tells who owns the file, and what an update does to it.

| Mode      | Owner       | What a Composer run does                                                                                                                                    |
| --------- | ----------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `managed` | the package | Writes the file again on each run, with the [`.prepend` and `.append`](#add-to-a-managed-file) of the project. A change of the project in the file is lost. |
| `seed`    | the project | Writes the file when it does not exist. After that, never changes it.                                                                                       |
| `merge`   | both        | Writes the file when it does not exist. On a package update, merges the change of the package into the file of the project. See [Merge](#merge).            |

## Ship files from a package

A package declares its files in `extra.foehn-scaffold.files` of its `composer.json`. The key is the path in the project. The value is the path in the package, or an object with a `source` and a `mode`. A string is a `managed` file.

```json
{
  "name": "acme/wordpress-layer",
  "extra": {
    "foehn-scaffold": {
      "files": {
        "nginx/foehn.conf": "scaffold/nginx/foehn.conf",
        "mago.toml": { "source": "scaffold/mago.toml", "mode": "merge" },
        ".env.example": { "source": "scaffold/.env.example", "mode": "seed" }
      }
    }
  }
}
```

- A path must be relative. A path that leaves the project or the package (`..`, `/etc/hosts`) stops the run.
- When the source in the package is executable, the file in the project is executable too.
- The package requires `studiometa/foehn-scaffold`, so that the project gets the plugin with the package.
- When a new version of the package does not ship a file any more, the plugin does not remove the file from the project.
- The project must allow the package. See [Allowed packages](#allowed-packages).

## Allowed packages

A package that ships files or [migrations](#migrations) can change the project. For this reason, the plugin uses only the packages that the project allows:

- the packages with a name that starts with `studiometa/foehn-`,
- the packages in `extra.foehn-scaffold.allowed-packages` of the root `composer.json`.

```json
{
  "extra": {
    "foehn-scaffold": {
      "allowed-packages": ["acme/wordpress-layer", "acme/wordpress-layer-dev"]
    }
  }
}
```

A name can have the `*` wildcard: `acme/wordpress-*` allows all the packages of `acme` with a name that starts with `wordpress-`. The plugin compares the names with the PHP function `fnmatch()`. Do not use `*` alone, because it allows all packages.

The plugin does not use a package that the project does not allow. The package writes no file, it does not replace a file of a lower layer, and its migrations do not run. The plugin shows a warning that names the package and tells how to allow it. `composer foehn:scaffold --check` shows the same warning, but it does not fail.

The packages of a dependency of an allowed package are not allowed automatically. Add each package that ships files to the list.

## Layers

Many packages can ship files. Only the [allowed packages](#allowed-packages) have a layer. A package that requires another package, directly or through other packages, is a higher layer. When two packages ship the same file, the file of the higher layer replaces the file of the lower layer.

For example, `acme/wordpress-layer` requires `acme/base`. Both ship `nginx/foehn.conf`. The project gets the file of `acme/wordpress-layer`.

To share files across many projects, a team builds its own layer on top of the [base layers](#the-base-layers) of Føhn. See [Agency Layer](./agency-layer.md).

When two packages ship the same file and neither requires the other, the plugin does not know which file to use. It stops with an error, and it writes nothing. Make one package require the other, or opt the file out in the project.

A package of `require-dev` can also replace a file of a lower layer. `composer install --no-dev` does not install that package, so the plugin does not write that file: the file of the lower layer does not replace it.

## The base layers

Føhn ships two layer packages. A layer package has the files **and** the dependencies of its layer, so the `composer.json` of a project stays short, and a release of the layer updates them all. The [starter](./starter-theme.md) requires the two packages.

| Package                     | Where in the project | Requires                                                                                                                     |
| --------------------------- | -------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| `studiometa/foehn-base`     | `require`            | `studiometa/foehn`, `studiometa/foehn-installer`, `studiometa/foehn-scaffold`, `wp-cli/wp-cli-bundle`, `composer/installers` |
| `studiometa/foehn-base-dev` | `require-dev`        | `studiometa/foehn-scaffold`, `pestphp/pest`, `carthage-software/mago`, `php-stubs/wordpress-stubs`                           |

The files of `studiometa/foehn-base`:

| File                                     | Mode      | Contents                                                                                                                                                              |
| ---------------------------------------- | --------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `config/nginx/foehn-http.conf`           | `managed` | The `limit_req_zone` of [`/_image/`](./images.md#rate-limiting-and-where-it-can-actually-go) and of the [browser error endpoint](./browser-errors.md#the-rate-limit). |
| `config/nginx/foehn-server.conf`         | `managed` | The `/_image/` rule for uploads on the local disk, and the rate limit of the browser error endpoint.                                                                  |
| `config/wordpress.production.config.php` | `merge`   | The WordPress constants of production.                                                                                                                                |
| `wp-cli.yml`                             | `merge`   | The path of WordPress core for WP-CLI.                                                                                                                                |

The files of `studiometa/foehn-base-dev`:

| File                      | Mode      | Contents                                                                                                                    |
| ------------------------- | --------- | --------------------------------------------------------------------------------------------------------------------------- |
| `tests/php/Pest.php`      | `managed` | The Pest helpers of a Føhn theme: `createFakeViewEngine()`, which records the templates it renders, and `createFakePost()`. |
| `tests/php/bootstrap.php` | `managed` | Loads the autoloader, `tests/php/stubs.php`, then the WordPress stubs of Føhn.                                              |
| `tests/php/stubs.php`     | `seed`    | The WordPress stubs of the project.                                                                                         |
| `phpunit.xml`             | `merge`   | The unit test suite in `tests/php/Unit`, for the code in `theme/app`.                                                       |
| `mago.toml`               | `merge`   | The configuration of Mago for `theme/app`.                                                                                  |
| `mago-foehn.toml`         | `managed` | The [conventions of Føhn](#the-conventions-of-foehn), checked by `mago guard`.                                              |

- The nginx files are not in the configuration of the server until you include them. Include `foehn-http.conf` in the `http` context, and `foehn-server.conf` in the `server` block of the site, before `location /`. With uploads in a bucket, the `/_image/` rule is different: see [Images](./images.md#serve-the-cache-from-the-webserver).
- To add your own Pest helpers, write them in `config/scaffold/tests/php/Pest.php.append`, without the `<?php` tag. See [Add to a managed file](#add-to-a-managed-file).
- Composer does not install the `require-dev` of a dependency, so the tools are in the `require` of `studiometa/foehn-base-dev`. `composer install --no-dev` does not install this package, and does not change its files.

### The conventions of Føhn {#the-conventions-of-foehn}

`mago-foehn.toml` has the rules of Føhn for the code of the project. The starter runs them in `composer lint`, so the CI of each project runs them:

```bash
mago --config mago-foehn.toml guard
```

The rules check which classes the project uses. They do not check the folders of the project, because discovery finds a class in any folder. A rule applies to each namespace of `theme/app/`, and also to the `*.config.php` files.

| The project does not use                      | Why                                                                                            |
| --------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| `Studiometa\Foehn\Cache\Ttl`                  | It is `@internal` in Føhn. A release can change or remove it without a note in the changelog.  |
| `Tempest\Support\**`, `Tempest\Generation\**` | Føhn installs these packages of Tempest for its own use. They are not part of the API of Føhn. |

The project can use the parts of Tempest that the documentation of Føhn shows: `Tempest\Container\` (`get()`, `Container`), `Tempest\Discovery\` (a [custom discovery](./custom-discovery.md), `DiscoveryCacheStrategy`) and `Tempest\Reflection\` (the `ClassReflector` that a discovery receives).

`studiometa/foehn-base-dev` manages the file: a release of Føhn can add a rule. When a new rule finds code that an older release allowed, the changelog says how to change the code.

- Mago does not merge two configuration files, so `mago-foehn.toml` has its own `[source]`: `theme/app`, with `vendor` in `includes`. When the code of the project is in another folder, give the folder to the command: `mago --config mago-foehn.toml guard src`.
- Put the rules of the project in `[guard]` of `mago.toml`, which the project owns, and add `mago guard` to the `lint` script. See the [guard of Mago](https://mago.carthage.software/latest/en/tools/guard/overview).
- To add a rule to `mago-foehn.toml` itself, write it in `config/scaffold/mago-foehn.toml.append`. See [Add to a managed file](#add-to-a-managed-file).

### Exact pins in the project

All Føhn packages have the same version, and each one requires the others at that exact version. A project requires the layer packages at one exact version, and also each Føhn package that the layers require:

```json
{
  "require": {
    "studiometa/foehn": "0.15.0",
    "studiometa/foehn-base": "0.15.0",
    "studiometa/foehn-installer": "0.15.0",
    "studiometa/foehn-scaffold": "0.15.0"
  },
  "require-dev": {
    "studiometa/foehn-base-dev": "0.15.0"
  }
}
```

Composer reads the stability flag of an exact prerelease version (`0.15.0-beta.1`) only in the root `composer.json`. Without the lines of `studiometa/foehn`, `studiometa/foehn-installer` and `studiometa/foehn-scaffold`, a prerelease of the layers does not install. Renovate updates the five lines in one pull request with the `Føhn` group of the [starter](./starter-theme.md#dependency-updates).

WordPress core (`johnpbloch/wordpress`) stays a direct dependency of the project: a security release of WordPress gets to the project in its own update, and does not wait for a release of Føhn.

## Configure the project

The project allows packages in `extra.foehn-scaffold.allowed-packages` of its root `composer.json` (see [Allowed packages](#allowed-packages)), and changes the files in `extra.foehn-scaffold.files`. `false` opts a file out: the plugin never writes it. An object with a `mode` replaces the mode that the package gives.

```json
{
  "extra": {
    "foehn-scaffold": {
      "allowed-packages": ["acme/wordpress-layer"],
      "files": {
        ".gitlab-ci.yml": false,
        "mago.toml": { "mode": "seed" }
      }
    }
  }
}
```

## Add to a managed file

The project cannot change a `managed` file, because each run writes it again. To add lines at the start or at the end of the file, write them in `config/scaffold/<path>.prepend` or `config/scaffold/<path>.append`. The plugin writes the `.prepend`, then the file of the package, then the `.append`.

```
config/scaffold/nginx/foehn.conf.append   →   added at the end of nginx/foehn.conf
```

The `.prepend` and `.append` apply only to the `managed` mode.

## Merge

A `merge` file has changes of the package and changes of the project. On `composer update`, the plugin does a three-way merge with `git merge-file`:

- the base: the file of the previous version of the package,
- the file of the project,
- the file of the new version of the package.

The plugin gets the previous version from the Composer cache, or downloads it. When the plugin has no previous version, for example on `composer install` or on `composer foehn:scaffold`, it does not change a `merge` file that exists.

### Conflicts

When the change of the package and the change of the project touch the same lines, the merge has a conflict. A conflict stops the run, and the plugin writes no file at all: a conflict marker must not get into a commit. `composer update` fails after Composer wrote `composer.lock` and `vendor/`. The files of the project stay as they were.

To resolve the conflict by hand on a local copy, do not commit `composer.lock` yet, and run:

```bash
composer foehn:scaffold --from-lock=HEAD --conflicts
```

The command compares `composer.lock` with the `composer.lock` of the last commit, and writes the conflict markers in the files. When `composer foehn:scaffold` fails on a conflict, its error gives the same command with `--conflicts`, with the same `--from-lock` reference. The markers follow `merge.conflictStyle` of your Git configuration. See [Apply an update from `composer.lock`](#apply-an-update-from-composer-lock).

A file that still has conflict markers is a conflict too: each run fails until you resolve it.

## Migrations

Some changes of a release are not a file: a config key that moved, a class that has a new name. A file mode cannot express them. A package declares a migration for the version that needs it, in `extra.foehn-scaffold.migrations`. The key is the version. The value is the path of a PHP script in the package, or an object with a `php` or a `rector` path.

```json
{
  "extra": {
    "foehn-scaffold": {
      "migrations": {
        "1.2.0": "migrations/1.2.0.php",
        "2.0.0": { "rector": "migrations/rector-2.0.0.php" }
      }
    }
  }
}
```

- **PHP script**: runs with the PHP of Composer, in its own process, in the project root.
- **Rector**: runs `vendor/bin/rector process --config=<path>` in the project root. The configuration gives the paths to change, relative to the project root. The project must require `rector/rector`.

Each migration gets these environment variables:

| Variable                     | Value                                            |
| ---------------------------- | ------------------------------------------------ |
| `FOEHN_SCAFFOLD_PACKAGE`     | The name of the package.                         |
| `FOEHN_SCAFFOLD_VERSION`     | The version of the migration, as declared.       |
| `FOEHN_SCAFFOLD_FROM`        | The previous version of the package.             |
| `FOEHN_SCAFFOLD_TO`          | The new version of the package.                  |
| `FOEHN_SCAFFOLD_PACKAGE_DIR` | The directory of the new version of the package. |

### When a migration runs

A migration runs once, on the update that crosses its version: from version A to version B, the plugin runs each migration whose version is after A and not after B. The plugin stores nothing in the project. The versions come from `composer.lock`: after the update, the next update starts from B, so the migration does not run again.

- On `composer update`, and on `composer foehn:scaffold --from-lock=<ref>`, after the plugin writes the files.
- The lowest layer first, and in each package the oldest version first.
- Not on `composer install`, not on a first install of the package, not on a downgrade, and not with `--check`.
- Not when the package version is a branch (`dev-main`): a branch has no place in the order of the versions.
- Not when the project does not allow the package. See [Allowed packages](#allowed-packages).
- Not when the files have conflicts (`--conflicts`). Resolve them, and run the same command again without `--conflicts`, with the same `--from-lock` reference.

A new version of the package keeps the migrations of the versions before it: an update from 1.0.0 to 2.0.0 runs the migrations of 1.2.0 and of 2.0.0.

A migration that fails stops the run with an error. The files are already written. Correct the problem, and run `composer foehn:scaffold --from-lock=HEAD` before you commit `composer.lock`. This runs all the migrations of the update again, so write each migration so that a second run changes nothing. For the same reason, do not run `--from-lock=HEAD` after a `composer update` that succeeded with the plugin on: the update already ran the migrations.

## `composer foehn:scaffold`

The command writes the files of the installed packages, as `composer install` does.

| Option                | What it does                                                                                                                        |
| --------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| `--check`             | Writes nothing. Exits with `1` when a file is not in the state that the packages ask for. Use it in a CI job that blocks the merge. |
| `--conflicts`         | Writes the conflict markers in the files instead of failing.                                                                        |
| `--from-lock[=<ref>]` | Applies the changes of the packages that changed since the `composer.lock` of the Git reference `<ref>`. The default is `HEAD`.     |

`--check` fails when a `managed` file is missing or differs from the file of the package with the `.prepend` and `.append`, when a `merge` file is missing, and when a file has conflict markers. It ignores `seed` files, because they belong to the project.

```yaml
scaffold:
  script:
    - composer install
    - composer foehn:scaffold --check
```

Add `-v` to list all the files, also the files that do not change.

## Apply an update from `composer.lock`

`composer update --no-plugins` updates the packages, but the plugin does not run, and it does not see the previous versions. `composer foehn:scaffold --from-lock=<ref>` applies the update later:

1. It reads the `composer.lock` of the Git reference `<ref>` (`git show <ref>:./composer.lock`). The default is `HEAD`, the last commit.
2. It compares it with the current `composer.lock`. A package with another version or another reference is an updated package. Its version in `<ref>` is the previous version.
3. It writes the files, as `composer update` does, with the previous versions as the bases of the `merge` files.

`vendor/` must have the versions of `composer.lock`: the command stops with an error when a package of `vendor/` has another version. Run `composer install` first.

```bash
composer update acme/wordpress-layer --no-plugins
composer install
composer foehn:scaffold --from-lock=HEAD
```

When the files already have the update, the command changes nothing. So you can run it again after you resolve a conflict.

## Renovate

Renovate runs `composer update` with `--no-plugins`, and it commits only `composer.json` and `composer.lock`. A `postUpgradeTasks` runs the scaffold after the update, and Renovate commits the files that the scaffold changed:

```json
{
  "packageRules": [
    {
      "matchManagers": ["composer"],
      "postUpgradeTasks": {
        "commands": [
          "composer install --no-interaction --no-progress",
          "composer foehn:scaffold --from-lock=HEAD"
        ],
        "fileFilters": ["**/*"],
        "executionMode": "branch"
      }
    }
  ]
}
```

- `HEAD` is the last commit of the base branch: Renovate runs the tasks before it commits the update.
- `fileFilters` selects the changed files that Renovate commits. `**/*` takes each file that the scaffold changed. Git ignores `vendor/`, so Renovate does not commit it. You can give a shorter list, such as the destinations of the scaffold files.
- `executionMode: "branch"` runs the commands once for each branch, after all the updates of the branch.
- On a conflict, the command fails and writes nothing. Renovate shows an artifact error on the pull request, and does not automerge it. To resolve the conflict, check out the branch, run `composer install` and `composer foehn:scaffold --from-lock=origin/main --conflicts` (with the name of the base branch), resolve the markers, and push the result.
- Renovate runs `postUpgradeTasks` only when its global configuration allows the commands, with `allowedCommands` (`allowedPostUpgradeCommands` in older versions of Renovate). The hosted Mend Renovate app does not run them. Use a self-hosted Renovate.

A CI job with `composer foehn:scaffold --check` makes sure that no update pull request merges without its scaffold files.
