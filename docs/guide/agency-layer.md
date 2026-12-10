# Agency Layer

A team that makes many sites puts the same files in each project: the CI configuration, the deploy script, the nginx rules of its hosting, the local environment. When each project has its own copy, the copies drift, and a change of the hosting is one manual pull request per project.

An agency layer is a Composer package of the team that ships these files, on top of the [base layers](./scaffold.md#the-base-layers) of Føhn. [`studiometa/foehn-scaffold`](./scaffold.md) writes the files into each project, and a release of the layer updates all the projects. This guide uses `acme/wordpress-layer` and `acme/wordpress-layer-dev` as the example.

## The packages

A layer has two packages, as Føhn has:

| Package                    | Requires                                         | Ships                                                                |
| -------------------------- | ------------------------------------------------ | -------------------------------------------------------------------- |
| `acme/wordpress-layer`     | `studiometa/foehn-base`, at an exact version     | The files of the hosting, the CI, nginx and the local environment.   |
| `acme/wordpress-layer-dev` | `studiometa/foehn-base-dev`, at the same version | The files of the tests: `vitest.config.ts`, end-to-end test helpers. |

A project then requires the two packages of the layer and WordPress core, and allows the layer packages to write their files:

```json
{
  "require": {
    "acme/wordpress-layer": "2027.1.0",
    "johnpbloch/wordpress": "^7.0"
  },
  "require-dev": {
    "acme/wordpress-layer-dev": "2027.1.0"
  },
  "extra": {
    "foehn-scaffold": {
      "allowed-packages": ["acme/wordpress-layer", "acme/wordpress-layer-dev"]
    }
  }
}
```

- The scaffold uses only the `studiometa/foehn-*` packages and the packages in `extra.foehn-scaffold.allowed-packages`. Without the list, the plugin skips the layer packages, with a warning, and writes only the files of the base layers. See [Allowed packages](./scaffold.md#allowed-packages).

- The layer packages have the dependencies of the layer, so the `composer.json` of a project stays short, and a release of the layer updates them all.
- WordPress core stays a direct dependency of the project. Renovate updates only the direct dependencies: a security release of WordPress gets to the project in its own update, and does not wait for a release of the layer.
- A project that needs another version of a dependency of the layer adds it to its own `require`.

## The layer package

One repository holds the two packages:

```
wordpress-layer/
├── composer.json               # acme/wordpress-layer
├── scaffold/                   # The files of acme/wordpress-layer
│   ├── .gitlab-ci.yml
│   ├── .ddev/config.yaml
│   ├── config/deploy.sh
│   ├── config/nginx/hosting.conf
│   └── .env.example
├── dev/
│   ├── composer.json           # acme/wordpress-layer-dev
│   └── scaffold/               # The files of acme/wordpress-layer-dev
└── tests/project/              # The test project. See "CI on a test project".
```

The `composer.json` of the layer requires `studiometa/foehn-base` at **one exact version**, and declares its files in `extra.foehn-scaffold.files`:

```json
{
  "name": "acme/wordpress-layer",
  "type": "library",
  "require": {
    "studiometa/foehn-base": "0.15.0",
    "humanmade/s3-uploads": "^3.0"
  },
  "extra": {
    "foehn-scaffold": {
      "files": {
        ".gitlab-ci.yml": "scaffold/.gitlab-ci.yml",
        "config/deploy.sh": "scaffold/config/deploy.sh",
        "config/nginx/hosting.conf": "scaffold/config/nginx/hosting.conf",
        ".ddev/config.yaml": { "source": "scaffold/.ddev/config.yaml", "mode": "merge" },
        ".env.example": { "source": "scaffold/.env.example", "mode": "seed" }
      }
    }
  }
}
```

- **The type is `library`.** A `metapackage` has no files, so the scaffold has nothing to read.
- **One exact version of `studiometa/foehn-base`.** One release of the layer is one version of Føhn, tested with the files of the layer. A range lets a project get a version of Føhn that the layer did not test.
- **The mode of each file.** Use `managed` for a file that the projects must not change, such as the CI configuration or the deploy script. A project adds lines to a `managed` file with `config/scaffold/<path>.append`. Use `merge` for a file that the projects change too, such as the ddev configuration. Use `seed` for a file that each project changes, and that the layer writes only once, such as `.env.example`. See [Modes](./scaffold.md#modes).
- **A file of `studiometa/foehn-base`.** The layer requires `studiometa/foehn-base`, so it is a higher layer: when it ships a file with the same path, its file replaces the file of `studiometa/foehn-base`. For example, a layer for uploads in a bucket ships its own `config/nginx/foehn-server.conf`. See [Layers](./scaffold.md#layers).
- **Migrations.** A release of the layer can change the files of a project that a mode cannot express, such as a moved config key. Declare a migration for the version. See [Migrations](./scaffold.md#migrations).

### Keys of the root `composer.json`

Composer reads some keys only in the `composer.json` of the project: `config.allow-plugins`, `repositories`, `minimum-stability`, `extra.installer-paths`, `scripts`, and root aliases such as `nette/php-generator: 4.2.3 as 4.2.1`. The scaffold reads `extra.foehn-scaffold` only there too, so a layer cannot allow itself in `allowed-packages`. A layer cannot set these keys. Put them in the project template of the team, and change them in each project when they change.

A project must allow the plugins of the layers:

```json
{
  "config": {
    "allow-plugins": {
      "carthage-software/mago": true,
      "composer/installers": true,
      "johnpbloch/wordpress-core-installer": true,
      "pestphp/pest-plugin": true,
      "studiometa/foehn-installer": true,
      "studiometa/foehn-scaffold": true
    }
  }
}
```

### Prereleases of Føhn

Composer reads the stability flag of an exact prerelease version (`0.15.0-beta.1`) only in the root `composer.json`. When the layer requires a prerelease of `studiometa/foehn-base`, each project must also require `studiometa/foehn`, `studiometa/foehn-base`, `studiometa/foehn-base-dev`, `studiometa/foehn-installer` and `studiometa/foehn-scaffold` at that version, or the install fails. Release a layer on a stable version of Føhn, and test a prerelease of Føhn on the test project of the layer only. See [Exact pins in the project](./scaffold.md#exact-pins-in-the-project).

## The dev layer

`acme/wordpress-layer-dev` requires `studiometa/foehn-base-dev` at the version that `acme/wordpress-layer` uses for `studiometa/foehn-base`, and ships the files of the tests:

```json
{
  "name": "acme/wordpress-layer-dev",
  "type": "library",
  "require": {
    "studiometa/foehn-base-dev": "0.15.0",
    "brianium/paratest": "^7.0"
  },
  "extra": {
    "foehn-scaffold": {
      "files": {
        "vitest.config.ts": { "source": "scaffold/vitest.config.ts", "mode": "merge" },
        "tests/e2e/helpers.ts": "scaffold/tests/e2e/helpers.ts",
        "tests/nginx/HostingTest.php": "scaffold/tests/nginx/HostingTest.php"
      }
    }
  }
}
```

- A project requires the dev layer in `require-dev`. Composer does not install the `require-dev` of a dependency, so the test tools go in the `require` of the dev layer.
- `composer install --no-dev` in production does not install the dev layer, and does not change its files.
- Release the two packages together, with the same version. A project requires them at the same version.

## The repository of the layer

Publish the two packages in a private Composer repository: Private Packagist, the package registry of your Git host, or Satis. Each project adds the repository to its `repositories`.

Use a version scheme of the team, such as `2027.1.0`. The version of the layer is not the version of Føhn: the layer has releases for its own files too.

## Renovate

### In the repository of the layer

Renovate updates `studiometa/foehn-base` and `studiometa/foehn-base-dev` in the layer, in one pull request:

```json
{
  "packageRules": [
    {
      "matchPackageNames": ["studiometa/foehn-base", "studiometa/foehn-base-dev"],
      "groupName": "Føhn",
      "groupSlug": "foehn"
    }
  ]
}
```

The group puts the change of `composer.json` and of `dev/composer.json` in one pull request. A Føhn release can change a file of `studiometa/foehn-base`, so the files of the test project change too. A `postUpgradeTasks` that runs `composer install --working-dir=tests/project` writes them, and Renovate commits them in the same pull request. See [Scaffold › Renovate](./scaffold.md#renovate) for the format.

### In each project

Each project runs the scaffold after Renovate updates the layer. Use the `postUpgradeTasks` of [Scaffold › Renovate](./scaffold.md#renovate), and group the two layer packages:

```json
{
  "packageRules": [
    {
      "matchPackageNames": ["acme/wordpress-layer", "acme/wordpress-layer-dev"],
      "groupName": "WordPress layer",
      "groupSlug": "wordpress-layer"
    }
  ]
}
```

A project CI job with `composer foehn:scaffold --check` makes sure that no update merges without its files.

## CI on a test project

The layer is code that each project runs. Test it on a project before each release. Put a test project in the repository of the layer, in `tests/project/`, with path repositories to the two packages:

```json
{
  "name": "acme/wordpress-layer-test-project",
  "type": "project",
  "repositories": [
    {
      "type": "path",
      "url": "../..",
      "options": { "symlink": false, "versions": { "acme/wordpress-layer": "2027.1.0" } }
    },
    {
      "type": "path",
      "url": "../../dev",
      "options": { "symlink": false, "versions": { "acme/wordpress-layer-dev": "2027.1.0" } }
    }
  ],
  "require": {
    "acme/wordpress-layer": "2027.1.0",
    "johnpbloch/wordpress": "^7.0"
  },
  "require-dev": {
    "acme/wordpress-layer-dev": "2027.1.0"
  },
  "extra": {
    "foehn-scaffold": {
      "allowed-packages": ["acme/wordpress-layer", "acme/wordpress-layer-dev"]
    }
  }
}
```

- Commit the files that the scaffold writes into `tests/project/`, as a project does. A change of a file of the layer then shows in the pull request as a change of the test project.
- The CI of the layer installs the test project, checks the files, and runs the checks that a project runs: `composer install`, `composer foehn:scaffold --check`, `git diff --exit-code`, `composer lint`, `composer test`. When it can, it also starts the site and runs `wp foehn verify` and the smoke tests.
- The update pull request of Føhn runs the same job, so the files of the layer are tested with the new version of Føhn before the release of the layer.

## Release age

The shared Renovate preset [`studiometa/renovate-config`](https://github.com/studiometa/renovate-config) waits 3 days after a release before it updates a package (`minimumReleaseAge`). An update goes through two steps:

```
Føhn release X.Y.Z
   │  3 days, then Renovate updates foehn-base in the layer
   ▼
layer: CI on the test project → release 2027.1.0
   │  3 days, then Renovate updates the layer in each project
   ▼
project: composer.lock + foehn:scaffold → CI → merge → deploy
```

A version of Føhn gets to the projects about 6 days after its release. The wait in the layer gives time to find a bad release of Føhn before a project gets it. The layer is a package of the team, and its CI already tested it, so a project can get it with no wait:

```json
{
  "packageRules": [
    {
      "matchPackageNames": ["acme/wordpress-layer", "acme/wordpress-layer-dev"],
      "minimumReleaseAge": null
    }
  ]
}
```

A security update of Føhn does not wait: the starter sets `vulnerabilityAlerts.minimumReleaseAge` to `null`. Set it in the layer and in the projects too.
