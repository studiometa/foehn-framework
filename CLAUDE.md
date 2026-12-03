# Claude Instructions for Føhn

## Project Overview

`studiometa/foehn` is a modern WordPress framework powered by Tempest Framework.
It provides attribute-based auto-discovery for hooks, post types, blocks, and more.

## Tech Stack

- **PHP 8.5+** (required for modern features)
- **Tempest Framework** - Discovery, DI container, reflection
- **Timber/Twig** - Template engine for WordPress
- **Pest** - Testing framework

## Project Structure

This is a monorepo containing multiple packages:

```
packages/
├── foehn/              # Core framework (studiometa/foehn)
│   ├── src/
│   │   ├── Attributes/ # PHP 8 attributes (#[AsAction], #[AsPostType], etc.)
│   │   ├── Blocks/     # Block rendering and management
│   │   ├── Console/    # CLI commands
│   │   ├── Contracts/  # Interfaces
│   │   ├── Discovery/  # Tempest discovery classes
│   │   ├── FSE/        # Full Site Editing support
│   │   ├── PostTypes/  # Post type and taxonomy builders
│   │   ├── Views/      # View engine abstraction
│   │   ├── Kernel.php  # Main bootstrap class
│   │   └── helpers.php # Global helper functions
│   ├── tests/
│   └── composer.json
│
├── installer/          # Composer installer plugin (studiometa/foehn-installer)
│   ├── src/
│   ├── tests/
│   └── composer.json
│
└── starter/            # Starter theme (studiometa/foehn-starter)
    ├── app/
    ├── templates/
    └── composer.json
```

## Commands

```bash
# Testing (from monorepo root)
composer test              # Run Pest tests for all packages
composer test:coverage     # Run with coverage

# Code Quality
composer lint              # Check code (mago lint + fmt --check)
composer fix               # Fix code (mago lint --fix + fmt)
composer analyse           # Static analysis (mago analyse)

# Formatting
npm run fmt                # Format markdown files
npm run fmt:check          # Check markdown formatting
```

## Development Guidelines

### Adding New Attributes

1. Create attribute in `src/Attributes/` with `#[Attribute]` annotation
2. Make it `final readonly class`
3. Use constructor promotion for all properties
4. Add corresponding Discovery class in `src/Discovery/`
5. Register discovery in `src/Discovery/DiscoveryRunner.php`
6. Add tests in `tests/Unit/Attributes/`

### Adding New Discoveries

1. Implement `Tempest\Discovery\Discovery` interface
2. Use `IsDiscovery` trait
3. Implement `discover()` to collect items
4. Implement `apply()` to register with WordPress
5. Add to appropriate phase in `DiscoveryRunner`

### Code Style

- Use `declare(strict_types=1)`
- Classes should be `final` unless designed for extension
- Attributes should be `readonly`
- Use constructor property promotion
- Run `composer fix` before committing

## Planning

Plans, specs and proposals live in GitHub issues on `studiometa/foehn-framework`, never in files (no `.planning/`, no planning pages in `docs/`). A large feature gets a parent spec issue with sub-issues. Milestones are weekly, named after the ISO week (`2026-W47`). Undecided ideas are issues with the `question` label.

Implemented behavior is documented in `docs/`. Maintained examples live in `packages/starter/` and `packages/demo/`.

### Rules for every feature

Written once here because every spec depends on them.

- **No closures in attribute arguments.** Discovery items reach the cache through `var_export`, so a callback is a method name resolved when `apply()` runs. A closure works in development and fails only in production, where caching is on.
- **Register on the hook that owns the API**, through the discovery phase — never at boot.
- **A missing platform function is a skip, not a fatal**, with a notice when `FoehnConfig::debug` is on.
- **Unit tests over stubs are load-bearing but not sufficient.** The 2026-08-19 fatal error passed 1409 of them. Anything that registers with WordPress needs a line in `packages/starter/tests/framework-smoke/` (the framework suite, run against the starter, not shipped to projects).
- **The demo and the starter follow the framework.** Each addition, refactoring or removal in `packages/foehn` or in an additional package (`foehn-acf`, `foehn-places`, `foehn-search`, and the next ones) updates `packages/demo` and `packages/starter` in the same pull request. The demo uses each new feature, so it is a maintained example of it. The starter uses a new feature when a new project needs it. Neither keeps code for a changed or removed API. A pull request that changes neither says why in its description.

### Rejected, with reasons

Recorded so the questions are not reopened without new information.

| Rejected                                                                | Because                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| ----------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| An ORM or DB layer                                                      | `PostQueryBuilder` and Timber models cover the WordPress data model. A second ORM over `wp_posts` fights the platform.                                                                                                                                                                                                                                                                                                                                       |
| A full router                                                           | Template hierarchy, `#[AsTemplateController]`, `#[AsRestRoute]`, and the shipped `#[AsRewriteRule]` cover it.                                                                                                                                                                                                                                                                                                                                                |
| Service providers                                                       | Discovery is the provider mechanism. Two ways to register one thing is worse than one.                                                                                                                                                                                                                                                                                                                                                                       |
| Sessions, broadcasting, mail, validation                                | WordPress or a plugin owns each; REST already validates through `args` schemas.                                                                                                                                                                                                                                                                                                                                                                              |
| A testing package, in any form                                          | `brain/monkey` (2.7.0, maintained) and `10up/wp_mock` already mock WordPress functions; `php-stubs/wordpress-stubs` covers static analysis. The Føhn-specific helpers stay in `packages/foehn/tests/`, private, where they already work — publishing sixty lines to serve people writing custom discoveries is a public API surface bought for a niche. Revisit if that niche turns out to be real.                                                          |
| Wrapping the WordPress AI Client                                        | `wp_ai_client_prompt()` is already provider-agnostic. Guardrails yes, a wrapper no. See [#109](https://github.com/studiometa/foehn-framework/issues/109).                                                                                                                                                                                                                                                                                                    |
| An MCP server                                                           | `WordPress/mcp-adapter` is that, maintained by the WordPress project. Abilities are the seam.                                                                                                                                                                                                                                                                                                                                                                |
| A different ACF storage engine                                          | ACF Extended Performance Mode, custom tables or a Føhn storage helper. With the static page cache and a persistent object cache, the `wp_postmeta` cost is not an issue for these sites (decided 2026-11-18).                                                                                                                                                                                                                                                |
| Translated slugs for post types and archives                            | Polylang Pro and WPML translate URL slugs. Føhn does not re-implement a feature of a multilingual plugin. With free Polylang, the slugs of custom post types stay in the default language, for example `/fr/venues/` (decided 2026-12-01).                                                                                                                                                                                                                   |
| Monolog or log channel configuration in `FoehnConfig`                   | wp-sentry (`WP_SENTRY_ENABLE_LOGS`, `\Sentry\logger()`) and the Monolog handlers of Sentry and OpenTelemetry own logs. Føhn gets a PSR-3 logger from its container, and a project gives its own logger; Føhn does not build a logging layer (decided 2026-12-03). See [#413](https://github.com/studiometa/foehn-framework/issues/413).                                                                                                                      |
| Export of `RequestTracer` to Sentry or OpenTelemetry                    | `RequestTrace` keeps no timing for each step, and it runs in development only, so it has no spans to export. wp-sentry tracing and `opentelemetry-auto-wordpress` own request spans (decided 2026-12-03). See [#413](https://github.com/studiometa/foehn-framework/issues/413).                                                                                                                                                                              |
| Føhn starting the Sentry or OpenTelemetry SDK, or reading a DSN         | wp-sentry (or `\Sentry\init()` in `wp-config.php`) and the OpenTelemetry SDK autoloader own that. Føhn's adapters use the SDK that is already started (decided 2026-12-03). See [#413](https://github.com/studiometa/foehn-framework/issues/413).                                                                                                                                                                                                            |
| `tempest/core` (`ExceptionProcessor`) and `tempest/log` as dependencies | `tempest/core` 3.21 adds `symfony/cache` and `filp/whoops`, its kernel does not run in Føhn, and its `ExceptionHandlerInitializer` uses Tempest Console and Router. The processor is about 15 lines, with no dedupe and no context. `tempest/log` needs Monolog, the `Environment` of Tempest Core and the `EventBus`. Føhn has its own `ExceptionReporter` seam (decided 2026-12-03). See [#413](https://github.com/studiometa/foehn-framework/issues/413). |

## Commit Guidelines

- Commit each logical step separately
- Use English commit messages
- Include `Co-authored-by: Claude <claude@anthropic.com>` trailer
- Pre-commit hook runs mago (PHP) and oxfmt (Markdown)

## Changelog

- **Never edit `CHANGELOG.md` directly.** Each pull request adds a fragment `.changelog/<slug>.md` (slug = branch name without its prefix, e.g. `fix/acf-block-field-values` → `acf-block-field-values.md`)
- A fragment only contains `### Added|Changed|Deprecated|Removed|Fixed|Security|Dependencies` headings, each followed by its entries — no `#`/`##` heading, no summary line
- **Do not write the pull request number**: the release appends `([#N])` and the link definition from the merged pull request that added the fragment
- Entries say what changed for a project and what a project must change, in English
- The `Changelog` check fails when a pull request changes `packages/**` or `docker/**` without a fragment; set the `no-changelog` label for changes users do not see (tests, refactors, tooling)
- Format and tooling: [`weareikko/changelog`](https://github.com/weareikko/changelog)

## Release Guidelines

- Each merge into `main` releases what its fragments describe: the `Release` workflow (`release.yml`) uses the [`weareikko/changelog`](https://github.com/weareikko/changelog#release-1) action. Do not tag, bump versions or create GitHub releases by hand. A merge without a fragment releases nothing
- The version follows the fragments from the highest version tag: on `0.x`, a breaking entry gives a minor, anything else a patch. `gh workflow run release.yml -f version=major` (or `minor`, `patch`) forces a bump
- Prereleases come only from `.changelog/prerelease`: a pull request adds it with one identifier (`alpha`, `beta`, `rc`), each merge with entries then releases the next prerelease (`0.7.0-rc.0`, `0.7.0-rc.1`), and the merge of the pull request that deletes it releases the stable version. A prerelease publishes the Vite plugin under the `next` dist-tag, creates a GitHub prerelease, and does not deploy the demo. Any other version publishes under `latest`. See [Prereleases](https://github.com/weareikko/changelog#prereleases)
- The `test` job runs first, on the merged commit. The `release` job then folds `.changelog/` into `CHANGELOG.md` as `## <version> - <date>`, runs `npm version <version> --workspaces --include-workspace-root` (every `package.json` and `package-lock.json`, and the root `version` script `scripts/move-pins.mjs` for the other pins), commits `Release <version>` on `main`, pushes the tag (semver, no `v` prefix) and creates the GitHub release, whose body links to `CHANGELOG.md`
- In the same run it then publishes the Vite plugin to npm, splits the packages to their mirrors (Packagist), builds and publishes the runtime image, and deploys the demo. A tag pushed with `GITHUB_TOKEN` starts no workflow, so `split.yml`, `docker.yml` and `deploy-demo.yml` are called from `release.yml`
- Every package carries the same version, PHP and npm alike, and every inter-package dependency requires that **exact** version: no caret, no range. So `composer create-project` and `npm install` get a combination somebody has run. `0.6.0` shipped a starter requiring `^0.5` — a caret on a `0.x` pins the minor, so create-project kept building `0.5.10` projects — and `foehn-acf` required `^0.5` up to `0.6.2`, so it could not be installed with the current framework
- The release moves each of these to the new version:
  - every `package.json` (the root, the Vite plugin, the starter and the demo): `version`, set by `npm version`
  - `packages/acf/composer.json`: `studiometa/foehn`
  - `packages/starter/composer.json` and `packages/demo/composer.json`: `studiometa/foehn` and `studiometa/foehn-installer`, and `studiometa/foehn-acf` in the demo
  - `packages/starter/package.json` and `packages/demo/package.json`: `@studiometa/foehn-vite-plugin`
  - the root `composer.json`: the `studiometa/foehn` version of the `packages/foehn` path repository, which the `foehn-acf` pin resolves against in the monorepo
  - `packages/demo/Dockerfile`: `ARG FOEHN_IMAGE`, to the previous release's `-db` variant (the image of the new release is built after the tag)
- The `test` job refuses the release when any `studiometa/foehn*` or `@studiometa/foehn-*` constraint in a package, the root path repository version, or the `version` of a `package.json` is not the version of the root `package.json`. A new inter-package dependency must hold the current version so the bump moves it
- The Vite plugin publishes to npm through trusted publishing. There is no `NPM_TOKEN`: the job proves its identity with an OIDC token, against a trusted publisher configured on npmjs.com that names this repository and `release.yml`. A rename of the workflow file, or a move of `npm publish` to another file, breaks publishing until the trusted publisher is updated
- The publish step (`JS-DevTools/npm-publish`) skips a version that npm already has. When a release run fails after the tag was pushed, replay it with "Re-run failed jobs": the publish job publishes the plugin if it is missing, and does nothing if it is there
