# Deploy Commands

A deploy changes the code, and WordPress and Føhn keep data derived from the code: the discovery cache, the rewrite rules, the page cache, the database schema. These commands rebuild that data. A deploy script runs them in production, in the order that [In a deployment script](/guide/verification#in-a-deployment-script) gives. See [CLI Commands](/guide/cli-commands) for the production rules.

## Order in a deploy

After `composer install`, the deploy script of the demo (`packages/demo/config/forge/deploy.sh`) runs:

```bash
vendor/bin/wp foehn deploy --warm               # the Føhn steps, in order: see below
vendor/bin/wp foehn cache:config --server=nginx # the page cache rules of this release
```

WP-CLI is a dependency of the project (`wp-cli/wp-cli-bundle`), so a deploy script runs `vendor/bin/wp`: the WP-CLI version of `composer.lock`, the same in development, in CI and on each server. Do not download a WP-CLI phar in the script.

A site with [search](/guide/search) also runs `wp foehn-search reindex` when the document classes change. A site with [machine translation](/guide/translate) runs `wp foehn-translate strings --from-memory`: it writes the translation files from the memory and needs no engine.

## The deploy command

`wp foehn deploy` runs the steps of a deploy that come after the install, in this order:

| Step | Command                            | What it does                                                                                                                                |
| ---- | ---------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| 1    | `foehn salts:generate --yes`       | Writes the [security keys](#security-keys) that are missing, and keeps the others.                                                          |
| 2    | `core update-db`                   | Runs the database upgrade of a new WordPress version. Does nothing when the database is up to date.                                         |
| 3    | `foehn migrate --force`            | Runs the pending [migrations](#migrations), after the database upgrade of WordPress.                                                        |
| 4    | `foehn discovery:clear`            | Clears the [discovery cache](#discovery-commands). `composer install` clears it too, and a new release scans again.                         |
| 5    | `foehn cache:clear`                | Clears the [page cache](#page-cache), the pages of the previous release, and the [Twig cache](/api/timber-config#twig-cache).               |
| 6    | `foehn cache:warm --sync`          | Fills the page cache from the sitemap. Only with `--warm`. A URL that does not warm is a warning, not a failure: a cold page still renders. |
| 7    | `foehn verify --profile=<profile>` | The [release gate](/guide/verification). `production` in production, skipped elsewhere by default.                                          |

A Composer update can bring a new WordPress version. Without step 2, WordPress asks for the upgrade in the admin, and the site runs the new code on the old database until someone clicks. On a multisite network, `core update-db` upgrades the main site only: run `wp core update-db --network` in the deploy script too.

```bash
# After composer install, on a production server
wp foehn deploy

# Fill the page cache again before the release gate
wp foehn deploy --warm

# A preview environment, with the report that CI keeps
wp foehn deploy --profile=updates --output=build/foehn-verification.json

# List the steps, and run nothing
wp foehn deploy --dry-run
```

| Option            | Effect                                                                                                                                 |
| ----------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| `--profile=<p>`   | The profile of the verify step: `production` or `updates`. Default: `production` when the environment is `production`, else no verify. |
| `--output=<path>` | Where verify writes its JSON report. Required with `--profile=updates`.                                                                |
| `--warm`          | Runs `cache:warm --sync` after `cache:clear`. Skipped, with a message, when the page cache is off in the environment.                  |
| `--dry-run`       | Lists the steps in order, and runs nothing.                                                                                            |

Each step is the WP-CLI command of the same name, run in the same process. The command prints the step before it runs it, such as `[3/6] wp foehn migrate --force`, then the output of that step. It stops at the first step that fails, with the exit status of that step: `1`, or `2` when `verify` could not reach a verdict. The steps after it do not run.

The command runs in production with no `--force`, because it is the deploy. Its `migrate` step runs as `migrate --force` does.

### A site that is not installed yet

WordPress must be installed. Føhn boots with the theme, and WP-CLI stops before the theme loads when the database has no tables, so `wp foehn deploy` does not exist on a new server. Check the database first. `wp core is-installed` exits with status `1` when WordPress is not installed. Any other status that is not `0` is a failure, such as a database that does not answer:

```bash
installed=0
vendor/bin/wp core is-installed --quiet || installed=$?

case "$installed" in
  0) vendor/bin/wp foehn deploy ;;
  1) echo 'WordPress is not installed yet: the Føhn steps wait for the first install.' ;;
  *) echo "wp core is-installed failed (status $installed)." >&2; exit "$installed" ;;
esac
```

## Migrations

```bash
# Run the migrations that have not run on this site, in order
wp foehn migrate

# In the release step of a production deploy
wp foehn migrate --force

# List the pending migrations, in order, and run nothing
wp foehn migrate --dry-run

# Each migration, run (with the time) or pending
wp foehn migrate:status
```

`migrate` runs the classes that implement `MigratesUp`, in natural order of their name, and records each one in the `foehn_migrations` option after it succeeds. It stops with exit status 1 at the first migration that throws an exception, when two migrations have the same name, and when another run holds the lock. In production, it runs only with `--force` or `--dry-run` (see [Production Environment](/guide/cli-commands#production-environment)). `migrate:status` changes nothing. See [Migrations](/guide/migrations).

## Discovery Commands

```bash
# List what discovery found, and where it came from
wp foehn discovery:list

# Scan every location and write the cache
wp foehn discovery:generate

# Clear the discovery cache
wp foehn discovery:clear

# Check cache status, per location, and list the classes discovery skipped
wp foehn discovery:status
```

The cache also fills itself on the first request that finds it missing. `composer install` clears it, and a request scans again when the [fingerprint](/guide/discovery-cache#fingerprint) of the code changes. See [Discovery Cache](/guide/discovery-cache) for more details on caching, and [Listing what was found](/guide/discovery-cache#listing-what-was-found) for `discovery:list`.

## Rewrite Rules

```bash
# Rebuild the rewrite rules, and forget the hash Foehn compares them against
wp foehn rewrite:flush
```

Foehn flushes on its own when the set of `#[AsRewriteRule]` declarations changes. This command is for when something else left the rules stale. See [Rewrite Rules](/guide/rewrite-rules#flushing-which-is-the-whole-difficulty).

## Page Cache

```bash
# Print the nginx rules that serve the cached pages, then write them
wp foehn cache:config --server=nginx
wp foehn cache:config --server=nginx --write

# Merge the Apache rules into web/.htaccess
wp foehn cache:config --server=apache --write

# Clear the whole cache and the Twig cache, or one URL and its page/** subtree
wp foehn cache:clear
wp foehn cache:clear --page=https://example.com/blog/

# Say if the cache is on, where it stores pages, and what it holds
wp foehn cache:status

# Fill the cache from the sitemap: queue the URLs, or request them now
wp foehn cache:warm
wp foehn cache:warm --sync --limit=50
```

`cache:config` needs `--server=nginx` or `--server=apache`. With `--write`, it writes `config/nginx/foehn-page-cache.conf`, or merges a block into `web/.htaccess`. Run it again after you change `app/page-cache*.config.php`. `cache:warm` queues the URLs through Action Scheduler; without Action Scheduler, use `--sync`.

`cache:clear` with no `--page` also deletes the compiled templates of the [Twig cache](/api/timber-config#twig-cache), in `wp-content/cache/foehn/twig`. Run it after you edit a template on the server.

A deploy runs `wp foehn cache:config --server=nginx --write && wp foehn cache:clear` after `composer install`. With `storage: PageCacheStorage::Bucket`, every deploy must run `wp foehn cache:clear`. See [Static Page Cache](/guide/page-cache#commands) and [Storing pages in the bucket](/guide/page-cache#storing-pages-in-the-bucket).

## Database Export

```bash
# Write a light, anonymized dump of the database
wp foehn db:export

# Stream it from production to a local file
ssh production 'wp foehn db:export -' > db.sql.gz

# Keep one year of revisions and orders
wp foehn db:export db.sql.gz --from=-1year
```

Writes a gzipped SQL dump to import locally. Users, user meta, comments and WooCommerce orders are anonymized, transients are left out, and revisions and orders older than the window are left out. A table no rule covers is exported without rows and listed at the end. See [Database Export](/guide/database-export) for every rule, the config file, and what is not anonymized.

## Security Keys

WordPress signs authentication cookies and nonces with eight keys. They live in the environment, so a project keeps them wherever it keeps its other secrets. `composer install` fills them into `.env` on a first install, and the generated `wp-config.php` refuses to serve a production request without them.

```bash
# Write the keys that are missing, and keep the others
wp foehn salts:generate --yes

# Rotate them — this logs every user out
wp foehn salts:generate --force

# Say which keys would be written, where, and which keys would be replaced
wp foehn salts:generate --dry-run
```

Without `--force`, the command writes only the keys that are missing, empty or still start with `change-me-`. It keeps the keys that are set. When all eight are set, it writes nothing, says so, and exits with status `0`. It changes no key that is set, so it runs in production too, and a deploy script can run `wp foehn salts:generate --yes` on each deploy.

`--force` rotates all eight keys. Rotating replaces the keys the current cookies were signed with, so every session ends. Before it rotates them, the command asks for confirmation. `--yes` skips the question, for a script. A dry run never prints a key.

### Where the keys come from

`wp-config.php` reads them in this order:

| Source                              | Notes                                                                                                                   |
| ----------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| `config/wordpress-salts.config.php` | Only if a project chooses to use a PHP file. Read first, so it wins.                                                    |
| Environment                         | The default. `.env`, container variables, a VM's environment, a secret pulled from a vault — anything that reaches PHP. |

`.env` is untracked and managed per install; `.env.example` lists the eight names empty, so they are visible without being committed. A value that is empty or still starts with `change-me-` counts as absent.

Because the environment is read, nothing has to end up in a file at all: export the keys from your orchestrator or your vault and the installer leaves them alone. It checks for them before generating.

If you would rather keep them in a PHP file, write one and it takes precedence:

```bash
wp foehn salts:generate --file=config/wordpress-salts.config.php
```

The command warns when that file exists and you rotate `.env`, since the file is what WordPress would still read.
