# Discovery

In a classic WordPress theme, `functions.php` grows into a long list of `add_action()`, `register_post_type()` and `require` calls. Each new feature needs a new line in that list, on the right hook. Føhn removes the list: you write a class with an attribute, and discovery finds the class and registers it with WordPress.

## How it works

Discovery reads the classes of your project and of the installed packages. It looks at the attributes of each class. Each kind of attribute has a discovery: `PostTypeDiscovery` reads `#[AsPostType]`, `BlockDiscovery` reads `#[AsBlock]`, and so on.

```php
<?php

namespace App\Models;

use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Models\Post;

#[AsPostType(name: 'event', singular: 'Event', plural: 'Events')]
final class Event extends Post {}
```

With this class in `app/Models/`, the `event` post type exists. No file lists the class, and no line calls `register_post_type()`.

A discovery does its work in two steps:

1. **`discover()`** runs once for each class. It reads the attribute and records an item: the attribute and the facts about the class that it needs later.
2. **`apply()`** runs once, at the phase of the discovery. It registers the items with WordPress.

## Where discovery looks

`DiscoveryLocations` reads `vendor/composer/installed.json`. A location is a PSR-4 namespace and its directory:

- the namespaces of your project, with the `app` directory of the theme;
- each installed package that requires a `tempest/*` package or sets `extra.tempest.can-discover`, such as `studiometa/foehn` and `studiometa/foehn-acf`.

The framework is a location too: its Twig extensions and its CLI commands are found the same way as yours. See [Making a package discoverable](/guide/custom-discovery#making-a-package-discoverable).

## Phases

WordPress accepts each registration only on its own hook: a post type before `init` is too early, a REST route needs `rest_api_init`. So each discovery declares a phase, and the [`DiscoveryRunner`](/api/discovery-runner) calls `apply()` at that phase:

| Phase   | WordPress hook                  | What registers                                                               |
| ------- | ------------------------------- | ---------------------------------------------------------------------------- |
| `Early` | `after_setup_theme`, priority 1 | Hooks, shortcodes, image sizes, Timber models, Twig extensions, CLI commands |
| `Main`  | `init`, priority 1              | Post types, taxonomies, meta, menus, blocks, patterns, crons, jobs, settings |
| `Late`  | `wp_loaded`, priority 1         | REST routes, template controllers, context providers, JSON-LD                |

A discovery with no [`#[AsDiscovery]`](/api/as-discovery) attribute runs in `Main`. In a phase, the discoveries run in the order of their class names. The full list of discoveries is in [DiscoveryRunner](/api/discovery-runner#discovery-phases).

## Registration order

A discovery registers its items in the order of the locations, and in a location, in the order of the class names. The scan reads the files in the order of the filesystem, which can be different on two servers. The sort makes the order the same on each server, with or without the [discovery cache](/guide/discovery-cache). The items of one class, such as the methods of a hook class, keep the order of their declaration.

[`#[AsPostType]`](/api/as-post-type#registration-order), [`#[AsTaxonomy]`](/api/as-taxonomy#registration-order), [`#[AsMenu]`](/api/as-menu#registration-order) and [`#[AsAcfOptionsPage]`](/api/as-acf-options-page#registration-order) have an `order` argument. These items register by `order` (lower first), then by class name, in all locations together.

A hook class registers its `#[AsAction]` and `#[AsFilter]` methods in the `Early` phase, on `after_setup_theme` at priority 1. A WordPress hook that fires before, such as `plugins_loaded` or `setup_theme`, never calls them. See [Hooks](/guide/hooks).

## Problems

A class that carries an attribute but breaks the contract of that attribute is skipped: `#[AsPostType]` on a class that does not extend `Timber\Post`, `#[AsCliCommand]` on a class without `CliCommandInterface`. Discovery records the class, the reason and the fix, and registers every other class. One broken class does not stop the site.

```bash
wp foehn inspect problems
```

See [Problems and Errors](/guide/troubleshooting) for the list of skips. With [`debug`](/api/foehn-config#debug) on, each problem is also a PHP warning on each request.

## The cache

The scan uses reflection on each request. In production, the [discovery cache](/guide/discovery-cache) stores the items, so a request reads them from a file and does not scan. `composer install` clears the cache, and the next request writes it again.

Because the items go into the cache through `var_export()`, an attribute never takes a closure. A callback is a method name, which `apply()` resolves.

## See what discovery found

```bash
wp foehn discovery:list              # each item, with its class and location
wp foehn discovery:status            # the cache, for each location, and the problems
wp foehn inspect                     # what the project declares, by name
```

See [Deploy Commands](/guide/cli-deploy#discovery-commands) and [Diagnostic Commands](/guide/cli-diagnostics#project-inspection).

## Next steps

- [Discovery Cache](/guide/discovery-cache): the cache strategies and the deploy.
- [Custom Discovery](/guide/custom-discovery): write a discovery for your own attribute.
- [DiscoveryRunner](/api/discovery-runner): the phases and the methods.
