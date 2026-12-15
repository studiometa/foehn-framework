# Discovery Cache

Føhn uses PHP reflection to discover attributes at runtime. While this provides a great developer experience, it can add overhead in production: the scan covers your theme's app directory _and_ the framework package, which is where its Twig extensions and CLI commands come from. The discovery cache stores discovery results to avoid that reflection.

::: tip
You do not have to run anything. `composer install` clears the cache, a new release scans again (see [Fingerprint](#fingerprint)), and the first request that finds the cache missing writes it — so a deploy warms itself. A deploy script does not need to delete the cache directory. `wp foehn discovery:generate` is there for when you would rather pay that first request's cost yourself, before traffic arrives.
:::

## Configuration

Set the strategy in `app/discovery.config.php`. The starter ships this file with the `FULL` strategy:

```php
<?php
// app/discovery.config.php

use Studiometa\Foehn\Config\DiscoveryConfig;
use Tempest\Discovery\DiscoveryCacheStrategy;

return new DiscoveryConfig(cacheStrategy: DiscoveryCacheStrategy::FULL);
```

Without a `discovery.config.php`, the strategy is `NONE`. See [DiscoveryConfig](/api/discovery-config), and [Configuration](/guide/configuration) for the other config files.

### Cache Strategies

| Strategy                          | Description                                          |
| --------------------------------- | ---------------------------------------------------- |
| `DiscoveryCacheStrategy::FULL`    | Cache all discoveries (vendor + app) - best for prod |
| `DiscoveryCacheStrategy::PARTIAL` | Cache only vendor discoveries - good for staging     |
| `DiscoveryCacheStrategy::NONE`    | Disable caching - use in development (the default)   |

### Custom Cache Path

By default, cache files are stored in `wp-content/cache/foehn/discovery/`. You can customize this:

```php
return new DiscoveryConfig(
    cacheStrategy: DiscoveryCacheStrategy::FULL,
    cachePath: WP_CONTENT_DIR . '/cache/my-theme/discovery',
);
```

## CLI Commands

### Generate Cache

Scan every discovery location and write the result to the cache. Optional — a request that finds the cache missing warms it — but useful when you want the scan to happen on your deploy rather than on the first visitor's page load.

```bash
wp foehn discovery:generate
```

Options:

- `--strategy=<strategy>` - Override configured strategy (full, partial)
- `--clear` - Clear existing cache before generating

```bash
# Generate with a specific strategy
wp foehn discovery:generate --strategy=full

# Clear and regenerate
wp foehn discovery:generate --clear
```

The command reports what it found:

```
Generating discovery cache using 'full' strategy...
Success: Discovery cache generated successfully (12 discoveries cached).

Cached discoveries:
  - HookDiscovery: 18 items
  - CliCommandDiscovery: 18 items
  - TwigExtensionDiscovery: 3 items
  - PostTypeDiscovery: 2 items
  ...
```

Nothing is applied while generating: the command builds and stores, so running it inside a booted request cannot register a hook twice.

### Clear Cache

Clear the discovery cache:

```bash
wp foehn discovery:clear
```

Run this command when you change code on a server and the release stays the same:

- Adding or removing attributed classes
- Changing attribute parameters
- Adding or removing a `*.config.php` file

A deploy does not need it: see [Fingerprint](#fingerprint).

### Check Status

View the current cache status:

```bash
wp foehn discovery:status
```

Output example:

```
Discovery Cache Status
======================

Strategy: full
Enabled: Yes
Cache path: /var/www/html/wp-content/cache/foehn/discovery
  ✓ Studiometa\Foehn\
  ✓ App\
Locations cached: 2/2
Fingerprint: 5f1c0e7a9b2d4c6e8f0a1b3c5d7e9f21
  composerLock: 0c3d5e7f9a1b2c4d6e8f0a2b4c6d8e0f
  release: 1.4.0
  project: dev-main@1a2b3c4d5e6f7a8b9c0d1e2f3a4b5c6d7e8f9a0b
Cache written for: this fingerprint

Problems: 0

Discovery cache is active and valid.
```

`Problems` lists the classes discovery skipped, with the reason and the fix: see [Problems and Errors](/guide/troubleshooting).

## Listing what was found

`discovery:status` answers how warm the cache is. It does not answer what registered, which is the question behind almost every "my post type is missing".

```bash
wp foehn discovery:list
```

```
PostTypeDiscovery (main) — 2 items
  location  className               implementsConfig  attribute
  App\      App\Models\Testimonial  false             AsPostType(name: testimonial, singular: Témoignage, plural: Témoignages)
  App\      App\Models\Product      false             AsPostType(name: product, singular: Produit, plural: Produits, hasArchive: true)

1 discovery with items, 0 empty.
Locations: Studiometa\Foehn\ (cached), App\ (scanned)
```

Three things in that output are the point of the command:

- **A discovery that found nothing is listed, not hidden.** `PostTypeDiscovery (main) — 0 items` is an answer; an absent line is not.
- **Each location says whether it was scanned or restored from the cache.** A cache written before your class existed reports zero items and no error, and this is the one line that makes that visible. Clear it with `wp foehn discovery:clear`.
- **Arguments are read back off the attribute instance**, so what you see is what was cached rather than what the source says. Arguments still holding their default are left out.

Listing registers nothing — discovery runs, `apply()` does not.

### Options

| Option                        | Effect                                                                          |
| ----------------------------- | ------------------------------------------------------------------------------- |
| `--discovery=<name>`          | One discovery. `Hook`, `HookDiscovery` and the fully qualified name all match.  |
| `--location=<namespace>`      | Only items found under this namespace, e.g. `--location=App`.                   |
| `--format=table\|json\|count` | `count` is one line per discovery; `json` is the same report, machine-readable. |

```bash
# Why is my hook not firing?
wp foehn discovery:list --discovery=Hook --location=App

# A project with thousands of items
wp foehn discovery:list --format=count
```

A discovery of your own appears here with no work: the renderer reflects whatever attribute the item holds. See [Custom Discovery](/guide/custom-discovery).

## Deployment Workflow

### Basic Deployment

```bash
# 1. Deploy your code
git pull origin main

# 2. Install dependencies — this also clears the discovery cache
composer install --no-dev --optimize-autoloader
```

The next request warms the cache. Add a third step only if you would rather that request were yours than a visitor's:

```bash
# 3. Optional: warm the cache before traffic arrives
wp foehn discovery:generate
```

### With CI/CD

Add to your deployment script:

```yaml
# GitHub Actions example
deploy:
  runs-on: ubuntu-latest
  steps:
    - name: Deploy code
      run: rsync -avz ./ user@server:/var/www/html/

    - name: Generate discovery cache
      run: |
        ssh user@server "cd /var/www/html && wp foehn discovery:generate"
```

### With Laravel Forge

In your deploy script:

```bash
cd /home/forge/example.com

git pull origin main
composer install --no-dev --optimize-autoloader

# Generate the Føhn discovery cache
vendor/bin/wp foehn discovery:generate

# Clear other caches
vendor/bin/wp cache flush
```

## Environment-Based Configuration

Add a config file for each environment. A file such as `discovery.local.config.php` or `discovery.staging.config.php` loads after `discovery.config.php` in that environment, and replaces it. It changes the discovery cache only: the hooks of `foehn.config.php` and the other configs keep their values.

```php
<?php
// app/discovery.local.config.php

use Studiometa\Foehn\Config\DiscoveryConfig;
use Tempest\Discovery\DiscoveryCacheStrategy;

return new DiscoveryConfig(cacheStrategy: DiscoveryCacheStrategy::NONE);
```

The suffix comes from `wp_get_environment_type()`: `.local` for `local`, `.dev` or `.development` for `development`, `.staging` or `.stg` for `staging`, `.production` or `.prod` for `production`.

## How It Works

1. **Without cache**: on each request, Føhn reflects over the classes of every discovery location — your app directory and every installed package that opts into discovery.

2. **With cache**: each location's results are stored, and a location that is cached is not scanned at all. This is why `discovery:status` reports how many of them are warm rather than a single yes or no.

3. **Warming**: a request that had to scan a location writes what it found, so the next one does not. Under `partial`, only vendor locations are written, because the app is rescanned every request anyway and the file would never be read. A cache that cannot be written — a read-only `wp-content` — is not an error: the page is served, and the scan happens again next time.

4. **Invalidation**: `composer install` and `composer update` delete the cache, through the same installer plugin that generates the web root. That is the deploy hook, and it needs no database and no WP-CLI. A cache written by a version of Føhn whose attributes have a different shape is ignored rather than half-restored. A cache written for other code, as the [fingerprint](#fingerprint) tells, is emptied, and discovery scans again. A cache that names a class that no longer exists, for example a class you deleted, is emptied too.

::: warning
One case invalidation does not cover: editing a class on a live server, with no new release and no `composer install`, leaves the cache describing the previous code — run `wp foehn discovery:clear`.
:::

### Fingerprint

The cache stores the fingerprint of the code it was written for. On each request, Føhn compares it with the fingerprint of the code that runs. When they are not the same, Føhn empties the cache, scans again and writes a new cache. A class that a deploy adds is then registered on the first request, also when the cache of the earlier release stays on disk: a cache directory shared between releases, a custom `DiscoveryConfig::$cachePath`, or a cache restored from a backup.

The fingerprint is a hash of three values. It does not read the discovered files, so it is cheap on each request:

| Value          | Source                                                                                                                                  |
| -------------- | --------------------------------------------------------------------------------------------------------------------------------------- |
| `composerLock` | The content of the `composer.lock` file of the project                                                                                  |
| `release`      | `service.version` in the `OTEL_RESOURCE_ATTRIBUTES` environment variable, the release that [error entries](/guide/troubleshooting) show |
| `project`      | The version and the Git commit of the project, as `composer install` wrote them in `vendor/composer/installed.php`                      |

A deploy that does not change `composer.lock`, does not run `composer install` in a Git checkout, and sets no `service.version` keeps the same fingerprint. Set `OTEL_RESOURCE_ATTRIBUTES=service.version=<release>` in the environment of each release, for example the Git commit or the tag that the deploy builds.

::: warning
Give PHP-FPM and WP-CLI the same `OTEL_RESOURCE_ATTRIBUTES`. When the two processes get different values, each one finds the cache of the other one out of date, and discovery scans again each time the process changes.
:::

`wp foehn discovery:status` shows the fingerprint, its values, and the fingerprint the cache was written for.

### Boot Cache

Before discovery restores its cache, Føhn needs two lists: the discovery locations, which it reads from Composer's `vendor/composer/installed.json`, and the `*.config.php` files, which it finds by walking each location. While the discovery cache is on, Føhn keeps both lists in `wp-content/cache/foehn/bootstrap.php`, so a request reads neither `installed.json` nor the directories.

- The path is fixed, also with a custom `cachePath`: Føhn reads the file before the config files.
- The file is written again when the [fingerprint](#fingerprint), the WordPress environment or the app directory changes.
- The file is also written again when a `*.config.php` file of the project is added, renamed or deleted. The file keeps the modification time of each directory of the project's own discovery locations, and a request compares them: one `stat()` for each directory, with no directory listing. A directory changed in the second of the scan is not trusted, so the request after it scans again.
- The directories of packages are not compared: they change with `composer.lock`, which is in the fingerprint.
- `discovery:clear` and `discovery:generate` delete it, and the next request writes it again.
- When the discovery cache is off, Føhn deletes the file and finds both lists on each request.

### What's Cached

Everything a discovery found, as the attribute instance that produced it plus the reflection facts that are not in the attribute — the class name, a method name, whether the class implements an interface. Values derived from an attribute are computed when the item is applied, not stored.

The cache holds the items of every discovery: the discoveries of Føhn, of the packages such as `studiometa/foehn-acf`, and your own. It also holds the classes that discovery skipped, so a request served from the cache still knows them. See the [list of discoveries](/api/discovery-runner#discovery-phases).

### Cache Format

Entries are written by `symfony/cache` as executable PHP, one per discovery location, so the opcode cache holds them. The files are an implementation detail: read them with `discovery:status`, and rewrite them with `discovery:generate`, rather than editing them.

## Troubleshooting

### Cache Not Working

1. Check if caching is enabled:

   ```bash
   wp foehn discovery:status
   ```

2. Ensure the cache directory is writable:

   ```bash
   chmod -R 755 wp-content/cache/foehn
   ```

3. Regenerate the cache:
   ```bash
   wp foehn discovery:generate --clear
   ```

### Changes Not Reflected

If your code changes aren't taking effect:

1. Clear the discovery cache:

   ```bash
   wp foehn discovery:clear
   ```

2. Clear PHP opcode cache:
   ```bash
   wp eval "opcache_reset();"
   ```

### Development Mode

Disable caching in development to see changes immediately. Set `DiscoveryCacheStrategy::NONE` in `discovery.local.config.php`, as shown in [Environment-Based Configuration](#environment-based-configuration).

## Performance Impact

| Scenario                | First Request | Subsequent Requests |
| ----------------------- | ------------- | ------------------- |
| No cache (development)  | ~50-100ms     | ~50-100ms           |
| Full cache (production) | ~50-100ms     | ~5-10ms             |

_Times are approximate and depend on the number of discovered classes._

## See Also

- [Installation Guide](/guide/installation)
- [CLI Commands](/guide/cli-commands)
- [API Reference: Kernel](/api/kernel)
