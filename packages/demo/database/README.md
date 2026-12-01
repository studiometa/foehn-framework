# The demo site, in a box

Everything needed to stand the portfolio up on a fresh WordPress, so nobody has to
recreate six projects and thirty photographs by hand.

```bash
ddev start
./database/restore.sh
```

## What is here

| File                | What it holds                                                          |
| ------------------- | ---------------------------------------------------------------------- |
| `demo.sql.gz`       | Posts, meta, options, menus, settings — the whole database, ~40 KB     |
| `media/`            | The 30 photographs as originals, `credits.json`, and the press kit PDF |
| `restore-media.php` | Puts the photographs back where the database says they are             |
| `fix-urls.php`      | Moves the site onto the URL this ddev project serves. Idempotent       |
| `restore.sh`        | The steps, in order                                                    |
| `fetch-media.py`    | How `media/` was produced, so the set is reproducible                  |

The content itself is written by the seeders in `theme/app/Seeders/` — languages, photographs, projects, press quotes (in ACF fields), pages, journal posts, testimonials, venues, settings and menus, in that order, each in English and in French. `wp foehn seed` runs them and builds the same site from nothing; they find what they write by slug or by Unsplash id, so a second run updates the content instead of duplicating it. `wp foehn seed --dry-run` lists them.

## Why three steps and not one

A WordPress site is not only its database.

**The database** is `demo.sql.gz`, and `ddev import-db` is enough for it.

**The photographs are not in it.** The demo offloads uploads to object storage, so
the files live in a RustFS bucket that no repository should contain. The originals
travel as plain JPEGs instead, and `restore-media.php` copies each one to the path
its attachment already claims — `get_attached_file()` returns an `s3://` path while
`humanmade/s3-uploads` is active, so the copy goes through the plugin's own stream
wrapper and lands in the bucket. The site then serves them from its own domain:
`.ddev/nginx/uploads-proxy.conf` maps `/wp-content/uploads/` to the bucket, so no
bucket hostname appears in any page. Sub-sizes are never shipped: they are rebuilt from
the original, which is also what proves the original arrived.

**Rewrite rules are not in it either.** They are derived from what the theme
registers, and registered rules do nothing until WordPress flushes them once. A
freshly imported database carries whatever the dump's site had, so `restore.sh`
flushes.

## The URL is not the dump's

A dump remembers the host it was taken on — `foehn-demo.ddev.site` for the one here.
A project renamed, or a ddev with a router domain of its own, is served somewhere
else entirely, and every guid, menu item and serialized option still names the old
host. `restore.sh` moves both halves onto `DDEV_PRIMARY_URL`, which is the only
answer the container itself can give:

`.env` first, because wp-config defines `WP_HOME` from it and a constant beats the
stored `home` option — so no amount of rewriting the database moves a site whose
`.env` still points elsewhere. `WP_SITEURL` is written as `${WP_HOME}/wp` and
follows on its own.

The database second, with `fix-urls.php`. It reads the old host out of the `siteurl`
row rather than through `get_option()`, which would hand back the constant, and
replaces the origin — scheme, host, port — across all tables. `--precise` keeps
serialized values intact. Then it clears the page cache, since pages cached under the
old host would keep serving its URLs.

To move a site without restoring it again:

```bash
ddev exec 'cd /var/www/html && wp eval-file database/fix-urls.php'
```

It changes nothing when there is nothing to move, and takes an explicit URL as an
argument for the cases where `DDEV_PRIMARY_URL` is not the answer.

## Rebuilding rather than restoring

```bash
ddev exec 'cd /var/www/html && wp site empty --yes'
ddev exec 'cd /var/www/html && wp foehn seed'
ddev exec 'cd /var/www/html && wp foehn rewrite:flush'
```

Slower, and the result is the same site — `demo.sql.gz` is a dump of a site seeded
exactly this way. `restore.sh` falls back to it when the dump is missing.

## Making the dump

`demo.sql.gz` is made with `wp foehn db:export`, from a site seeded from nothing:

```bash
ddev exec 'cd /var/www/html && wp db reset --yes'
ddev exec 'cd /var/www/html && wp core install --url="$DDEV_PRIMARY_URL" --title="Foehn Demo" --admin_user=admin --admin_password=admin --admin_email=admin@example.com --skip-email'
ddev exec 'cd /var/www/html && wp theme activate demo-theme && wp plugin activate s3-uploads advanced-custom-fields action-scheduler polylang'
ddev exec 'cd /var/www/html && wp foehn seed && wp foehn rewrite:flush'
ddev exec 'cd /var/www/html && wp foehn db:export database/demo.sql.gz'
```

The export follows `theme/app/db-export.config.php`. It anonymizes users, keeps no password hash, and leaves out transients. The administrator keeps its `admin` login because its email is on `example.com`, and `restore.sh` sets its password again. The Action Scheduler tables are exported empty: the cron jobs are scheduled again on the first request.

The same command makes a light copy of a production database. See [Database Export](https://studiometa.github.io/foehn-framework/guide/database-export).

## The photographs

Thirty images from a single Unsplash collection,
[Minimal BW](https://unsplash.com/collections/2393384/minimal-bw), curated into six
series. One collection on purpose: a portfolio has to look like one body of work,
and the Swiss layout depends on the images sharing a treatment.

`credits.json` carries the photographer's name and profile URL for every file.
`MediaSeeder` writes both onto the attachment as post meta, and
`templates/components/photograph.twig` prints them under every plate. That is a
licence requirement, not decoration — the smoke test asserts that the number of
credits on a project page equals the number of photographs, so a template that drops
them fails CI.

To refresh or change the set, `fetch-media.py` takes an Unsplash access key in
`UNSPLASH_ACCESS_KEY` and rewrites `media/`. It triggers each photo's
`download_location`, which the Unsplash API terms require. No key is stored here.
