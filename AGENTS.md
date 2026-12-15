# Føhn

Føhn is a WordPress framework on Tempest discovery. PHP attributes (`#[AsPostType]`, `#[AsBlock]`, `#[AsAction]` and others) declare what a theme registers, and discoveries register it with WordPress.

[`CONTEXT.md`](CONTEXT.md) defines the domain terms. Use them with one meaning each.

## Stack

- PHP 8.5+, Tempest discovery and container, Timber and Twig.
- Pest for PHP tests, `node --test` for JavaScript tests.
- Mago (lint, format, analysis) for PHP, oxfmt for Markdown.

## Packages

| Path                   | Package                         | What it is                                                           |
| ---------------------- | ------------------------------- | -------------------------------------------------------------------- |
| `packages/foehn`       | `studiometa/foehn`              | The framework.                                                       |
| `packages/acf`         | `studiometa/foehn-acf`          | ACF blocks, field groups and options pages.                          |
| `packages/places`      | `studiometa/foehn-places`       | Place locator: post type, geocoder, spatial search, facets.          |
| `packages/search`      | `studiometa/foehn-search`       | Native search with Loupe, in SQLite.                                 |
| `packages/bergamot`    | `studiometa/foehn-bergamot`     | Composer plugin and runner for the local translation engine.         |
| `packages/translate`   | `studiometa/foehn-translate`    | Machine translation: translator drivers, memory, theme strings.      |
| `packages/installer`   | `studiometa/foehn-installer`    | Composer plugin that makes the web root and `wp-config.php`.         |
| `packages/scaffold`    | `studiometa/foehn-scaffold`     | Composer plugin that keeps the project files of packages up to date. |
| `packages/base`        | `studiometa/foehn-base`         | Base layer: Føhn, WP-CLI and the generic project files.              |
| `packages/base-dev`    | `studiometa/foehn-base-dev`     | Development layer: Pest, Mago and their configuration files.         |
| `packages/vite-plugin` | `@studiometa/foehn-vite-plugin` | Vite plugin for Føhn themes.                                         |
| `packages/starter`     | `studiometa/foehn-starter`      | The theme that `composer create-project` installs.                   |
| `packages/demo`        | `studiometa/foehn-demo`         | A theme that uses each feature. It is deployed.                      |
| `docs/`                | —                               | The documentation site.                                              |
| `docker/`              | —                               | The runtime image.                                                   |

## Commands

Run all commands from the monorepo root. Pest needs `--test-directory`, so do not run it from a package folder.

```bash
composer test          # all PHP suites (composer test:foehn, test:acf, test:places, ...)
composer test:smoke    # the framework smoke suite, against the starter
composer lint          # mago lint + mago fmt --check + mago guard (package boundaries)
composer fix           # mago lint --fix + mago fmt
composer analyse       # mago analyse, with the baseline in mago-baseline.toml
composer analyse:baseline # remove the baseline entries of the issues you fixed
npm run test:editor    # JavaScript tests of packages/foehn
npm run fmt:check      # Markdown format
```

The pre-commit hook runs `composer fix` on PHP files and oxfmt on Markdown files.

## Code

- `declare(strict_types=1)` in each PHP file.
- Classes are `final` unless they are made for extension. Use constructor property promotion.
- An attribute is a `final readonly class` in `src/Attributes/`, with `#[Attribute]`. Its constructor gives all its arguments and their defaults.
- A discovery implements `Tempest\Discovery\Discovery` with the `IsDiscovery` trait. `discover()` records items. `apply()` registers them with WordPress. `#[AsDiscovery(phase: ...)]` sets the phase (`Early`, `Main`, `Late`). With no attribute, the phase is `Main`.
- Tests go in the `tests/` folder of the package, with the same folders as `src/`.
- `mago guard` checks the package boundaries: `[guard]` in `mago.toml`, and `mago-guard-foehn.toml` for `foehn` and `acf`, which share a namespace. `foehn` does not use the other packages, an add-on uses only what its `composer.json` requires and no `@internal` class of `foehn`, and `installer` uses only Composer. When a package gets a new dependency, update its rule.

## Rules for each feature

- **No closures in attribute arguments.** Discovery items go into the cache through `var_export`. A callback is a method name that `apply()` resolves. A closure works in development and fails in production, where the cache is on.
- **Register on the hook that owns the API**, through the discovery phase. Never register at boot.
- **A missing platform function is a skip, not a fatal error.** Show a notice when `FoehnConfig::debug` is on.
- **Unit tests on stubs are not sufficient.** Each feature that registers with WordPress also needs a test in `packages/starter/tests/framework-smoke/`. This suite runs against the starter, and projects do not get it.
- **The demo and the starter follow the framework.** A pull request that adds, changes or removes something in a package also updates `packages/demo` and `packages/starter`. The demo uses each new feature. The starter uses a feature when a new project needs it. Neither keeps code for an API that changed or was removed. A pull request that changes neither says why in its description.

## Out of scope

Føhn does not do these things. Do not propose them again without new information.

- **An ORM or a database layer.** `PostQueryBuilder` and Timber models cover the WordPress data model.
- **A full router.** The template hierarchy, `#[AsTemplateController]`, `#[AsRestRoute]` and `#[AsRewriteRule]` cover routing.
- **Service providers.** Discovery is the provider mechanism.
- **Sessions, broadcasting, mail, validation.** WordPress or a plugin owns each one. REST validates through `args` schemas.
- **A testing package.** `brain/monkey`, `10up/wp_mock` and `php-stubs/wordpress-stubs` cover it. The Føhn test helpers stay private in `packages/foehn/tests/`.
- **A wrapper around the WordPress AI Client.** `wp_ai_client_prompt()` is already provider-agnostic.
- **An MCP server for the site.** `WordPress/mcp-adapter` does it. Abilities are the seam.
- **A different ACF storage engine.** With the page cache and a persistent object cache, `wp_postmeta` is fast enough.
- **Translated slugs for post types and archives.** Polylang Pro and WPML do it.
- **A logging layer or log channels in `FoehnConfig`.** Føhn gets a PSR-3 logger from its container. wp-sentry and the Monolog handlers own logs.
- **Starting the Sentry or OpenTelemetry SDK, or reading a DSN.** wp-sentry and the OpenTelemetry autoloader own that. Føhn adapters use the SDK that is already started.
- **`tempest/core` and `tempest/log` as dependencies.** Their kernel does not run in Føhn, and they add heavy dependencies. Føhn has its own `ExceptionReporter` seam.
- **A Twig `{% cache %}` tag.** The static page cache covers the need.
- **An import map for theme scripts.** Vite bundles the imports.

## Planning

Plans, specs and ideas go in GitHub issues on `studiometa/foehn-framework`, never in files of the repository. `docs/` documents only what is implemented.

## Changelog

- Never edit `CHANGELOG.md`. Each pull request adds a fragment `.changelog/<slug>.md`. The slug is the branch name without its prefix: `fix/acf-block-field-values` gives `acf-block-field-values.md`.
- A fragment has only `### Added|Changed|Deprecated|Removed|Fixed|Security|Dependencies` headings with their entries. No `#` or `##` heading, no summary line, no pull request number (the release adds it).
- An entry says what changed for a project and what a project must change. Start a breaking entry with `**Breaking:**`, or the release makes a patch.
- The `Changelog` check fails when a pull request changes `packages/**` or `docker/**` with no fragment. Set the `no-changelog` label for changes that users do not see (tests, refactors, tooling).
- Format and tools: [`weareikko/changelog`](https://github.com/weareikko/changelog).

## Release

- Each merge into `main` that adds fragments releases a version, through `.github/workflows/release.yml`. Merged Renovate pull requests also release, with a "Dependencies" entry. Do not tag, change versions or create GitHub releases by hand.
- On `0.x`, a breaking entry gives a minor version, any other entry a patch. `gh workflow run release.yml -f version=major|minor|patch` forces a bump.
- A `.changelog/prerelease` file with one identifier (`alpha`, `beta`, `rc`) makes each merge release a prerelease. The pull request that deletes it releases the stable version. The first prerelease ends in `.0`, and the bump follows the entries: on `0.x`, a non-breaking entry after `0.14.0` gives `0.14.1-beta.0`. A prerelease publishes the Vite plugin under the `next` dist-tag, pushes only the `<version>` and `<version>-db` image tags (`latest` does not move) and does not deploy the demo. Composer reads stability flags only from the root `composer.json`, so the starter and the demo must require each Føhn package that a layer requires, with the exact version, or `create-project --stability=beta` cannot resolve them. See `docs/guide/upgrading.md#prereleases`.
- The release job writes `CHANGELOG.md`, runs `npm version` on all workspaces (its `version` script, `scripts/move-pins.mjs`, moves the other pins), commits `Release <version>`, pushes the tag (no `v` prefix) and creates the GitHub release. Then it publishes the Vite plugin to npm, splits the packages to their mirrors, builds the runtime image and deploys the demo.
- All packages have the same version. Each dependency between packages requires that exact version, with no caret and no range. The `test` job refuses a release when a `studiometa/foehn*` or `@studiometa/foehn-*` constraint, the root path repository version, or a `package.json` version is not the root `package.json` version. A new dependency between packages must use the current version.
- The starter and the demo also require each Føhn package that a package they require asks for (`studiometa/foehn-base` requires `studiometa/foehn`, `studiometa/foehn-installer` and `studiometa/foehn-scaffold`), at the same exact version. Composer reads the stability flag of an exact prerelease version only in the root `composer.json`, so without these pins a prerelease does not install.
- The Vite plugin publishes to npm through trusted publishing (OIDC). There is no `NPM_TOKEN`. If you rename `release.yml` or move `npm publish` to another file, update the trusted publisher on npmjs.com.
- When a release run fails after the tag is pushed, use "Re-run failed jobs". The publish step skips a version that npm already has.
