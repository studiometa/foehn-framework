# DiscoveryRunner

Orchestrates discovery across the WordPress lifecycle. Scanning, location building and caching come from `tempest/discovery`; what the runner adds is timing — WordPress will not accept a post type before `init`, so it discovers once and then calls `apply()` on each discovery at the phase that discovery declares.

## Signature

```php
<?php

namespace Studiometa\Foehn\Discovery;

use Psr\Cache\CacheItemPoolInterface;
use Studiometa\Foehn\Config\FoehnConfig;
use Tempest\Container\Container;
use Tempest\Discovery\Discovery;
use Tempest\Discovery\DiscoveryCache;
use Tempest\Discovery\DiscoveryLocation;

final class DiscoveryRunner
{
    public function __construct(
        Container $container,
        DiscoveryCache $cache,
        CacheItemPoolInterface $pool,
        DiscoveryLocations $locations,
        ?FoehnConfig $config = null,
        ?DiscoveryFingerprint $fingerprint = null,
    );

    public function runEarlyDiscoveries(): void;
    public function runMainDiscoveries(): void;
    public function runLateDiscoveries(): void;
    public function hasRun(DiscoveryPhase $phase): bool;

    /** @return array<class-string<Discovery>, Discovery> */
    public function getDiscoveries(): array;

    /** @return array<class-string<Discovery>, int> */
    public function warmCache(DiscoveryCache $cache): array;

    /** @return list<array{class: string, attribute: string, reason: string, fix: string|null}> */
    public function problems(): array;

    public function wasRestoredFromCache(DiscoveryLocation $location): bool;
}
```

## Methods

| Method                                                                  | Description                                                                                                                                            |
| ----------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `runEarlyDiscoveries()`, `runMainDiscoveries()`, `runLateDiscoveries()` | Call `apply()` on the discoveries of the phase. The kernel calls them                                                                                  |
| `hasRun()`                                                              | Whether a phase ran                                                                                                                                    |
| `getDiscoveries()`                                                      | The discoveries, by class, with their items. It discovers first when it has not                                                                        |
| `warmCache()`                                                           | Scan each location and write the cache, with its fingerprint. Returns the number of items of each discovery. `wp foehn discovery:generate` calls it    |
| `problems()`                                                            | The classes discovery skipped, with the reason and the fix. Recorded on each request, also with `debug` off, and restored from the cache with the rest |
| `wasRestoredFromCache()`                                                | Whether a location was restored from the cache rather than scanned. `wp foehn discovery:list` uses it to explain a list with no item                   |

## Which discoveries run

Nothing lists them. A class implementing `Tempest\Discovery\Discovery` inside a scanned location is found, resolved from the container and run — the framework's own included. That is what lets a package or a theme's `app/` directory add one; see [Custom Discovery](/guide/custom-discovery).

The phase comes from [`#[AsDiscovery]`](./as-discovery) on the class, defaulting to `DiscoveryPhase::Main`. Within a phase, discoveries apply in class name order.

## Discovery phases

```
after_setup_theme → runEarlyDiscoveries() → DiscoveryPhase::Early
init              → runMainDiscoveries()  → DiscoveryPhase::Main
wp_loaded         → runLateDiscoveries()  → DiscoveryPhase::Late
```

`Kernel` registers all three at priority 1. Each phase runs at most once; a second call is a no-op, which is what `hasRun()` reports.

| Phase   | `studiometa/foehn`                                                                                                                                                                                                                                                                                                                                                                                                                                                                   | Packages                                                                                                                                                 |
| ------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Early` | `CliCommandDiscovery`, `HookDiscovery`, `ImageSizeDiscovery`, `ShortcodeDiscovery`, `TimberModelDiscovery`, `TwigExtensionDiscovery`                                                                                                                                                                                                                                                                                                                                                 | —                                                                                                                                                        |
| `Main`  | `AbilityDiscovery`, `AdminListDiscovery`, `BlockBindingDiscovery`, `BlockCategoryDiscovery`, `BlockDiscovery`, `BlockPatternDiscovery`, `BlockStyleDiscovery`, `BlockVariationDiscovery`, `CronDiscovery`, `CustomizerSectionDiscovery`, `DiscoveryProblems`, `ExceptionReporterDiscovery`, `JobDiscovery`, `MenuDiscovery`, `MigrationDiscovery`, `PostMetaDiscovery`, `PostTypeDiscovery`, `RewriteRuleDiscovery`, `SeederDiscovery`, `SettingsPageDiscovery`, `TaxonomyDiscovery` | `AcfBlockDiscovery`, `AcfFieldGroupDiscovery`, `AcfOptionsPageDiscovery` (`studiometa/foehn-acf`); `SearchDocumentDiscovery` (`studiometa/foehn-search`) |
| `Late`  | `ContextProviderDiscovery`, `JsonLdDiscovery`, `RestRouteDiscovery`, `TemplateControllerDiscovery`                                                                                                                                                                                                                                                                                                                                                                                   | —                                                                                                                                                        |

Some discoveries register nothing with WordPress in `apply()`. `DiscoveryProblems` holds the classes that the other discoveries skipped. `ExceptionReporterDiscovery`, `MigrationDiscovery` and `SeederDiscovery` keep class names that `report()`, `wp foehn migrate` and `wp foehn seed` read when they run.

## How a request builds them

1. **Locations.** `DiscoveryLocations` reads Composer's `installed.json` for the project's own namespaces plus every package that opts into discovery.
2. **First pass.** Every location is scanned for classes implementing `Discovery`.
3. **Second pass.** Those classes are resolved from the container and every scanned class is handed to each one's `discover()`.
4. **Phases.** At `after_setup_theme`, `init` and `wp_loaded`, `apply()` is called on the discoveries belonging to that phase.

Both passes read the discovery cache: a location whose entry is warm is restored rather than scanned. Before the first pass, a cache written for other code, as `DiscoveryFingerprint` tells, or a cache that names a deleted class is emptied. A location that had to be scanned is written back, so the next request does not scan it — see [Discovery Cache](/guide/discovery-cache).

## Related

- [Guide: Discovery](/guide/discovery)
- [#[AsDiscovery]](./as-discovery)
- [Guide: Custom Discovery](/guide/custom-discovery)
- [Guide: Discovery Cache](/guide/discovery-cache)
- [FoehnConfig](./foehn-config)
