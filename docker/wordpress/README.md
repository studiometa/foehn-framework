# The WordPress runtime image

The source of `ghcr.io/studiometa/foehn-wordpress`. This file is for editing the
image; **what it does and how a project uses it is documented in
[the Docker Image guide](../../docs/guide/docker-image.md)**, and that guide is the
one to update when behaviour changes.

|              |                                                                                    |
| ------------ | ---------------------------------------------------------------------------------- |
| **Image**    | `ghcr.io/studiometa/foehn-wordpress`                                               |
| **Tags**     | `latest`, a release number to pin one, and `-db` on either for the variant         |
| **Base**     | [`webdevops/php-nginx`](https://github.com/webdevops/Dockerfile) (alpine), PHP 8.5 |
| **Web root** | `/app/web`                                                                         |
| **Health**   | `GET /healthcheck`, answered by PHP-FPM                                            |

One PHP version, because Føhn has one: its Composer constraint is `^8.5`, so an
image below that could not install the framework it exists to run. `PHP_VERSION`
is still a build argument — when the floor moves, the move is one line.

## What is in here

| File                                          | What it is                                                            |
| --------------------------------------------- | --------------------------------------------------------------------- |
| `Dockerfile`                                  | Both stages: `base` and `db`                                          |
| `nginx/conf.d/proxy-scheme.conf`              | `real_ip` and the `map` that recovers the forwarded scheme            |
| `nginx/conf.d/uploads-cache.conf`             | The `proxy_cache_path` and zone of the media proxy and `/_image/`     |
| `nginx/conf.d/00-cache-log.conf`              | The access log format that records the cache status of the two        |
| `nginx/conf.d/image-limit.conf`               | The `limit_req` zone `/_image/` needs                                 |
| `nginx/conf.d/browser-errors-limit.conf`      | The `limit_req` zone the browser error endpoint needs                 |
| `nginx/fastcgi_params`                        | Upstream's, one line apart: `HTTPS` from `X-Forwarded-Proto`          |
| `nginx/vhost.common.d/05-nosniff.conf`        | `X-Content-Type-Options: nosniff` on every response, once             |
| `nginx/vhost.common.d/20-healthcheck.conf`    | The `location` that passes `/healthcheck` to PHP-FPM                  |
| `nginx/vhost.common.d/30-browser-errors.conf` | `POST /wp-json/foehn/v1/browser-errors` behind a rate limit           |
| `nginx/templates/uploads-proxy.conf.template` | `/wp-content/uploads/` served from object storage                     |
| `nginx/templates/image-cache.conf.template`   | `/_image/` served from the bucket, without booting WordPress          |
| `php/zz-container.ini`                        | PHP settings that belong to running in a container                    |
| `php/healthcheck.php`                         | A health endpoint that fails when PHP is down, not only when NGINX is |
| `entrypoint.d/`                               | Boot-time scripts, in the order below                                 |
| `bin/foehn-backup*`                           | The three backup jobs cron runs, and the file they source             |
| `bin/foehn-cron`                              | The job that runs `wp cron event run --due-now`                       |
| `db/`                                         | Everything the `-db` stage adds: MariaDB service, supervisor, PHP ini |

`vhost.common.d/05-nosniff.conf` sends `X-Content-Type-Options: nosniff` on every response, and hides the copy that PHP sends (`fastcgi_hide_header`), so a page has it once. The two templates have no `add_header`, so their locations, `@uploads_not_found` included, inherit it. Do not add one: an `add_header` in a location drops every `add_header` of the `server` level there.

The NGINX workers run as `application`, the user of PHP-FPM, and not as the `nginx` user of the base image (`Dockerfile`). NGINX writes a cache file `0600` in a directory `0700`, so only its own user can delete it. Føhn deletes the cache file of a deleted media and of a forgotten transform from PHP, so PHP and NGINX must be the same user.

`entrypoint.d` is ordered, and the numbers carry meaning:

| Script                               | Why there                                                              |
| ------------------------------------ | ---------------------------------------------------------------------- |
| `30-mariadb.sh` (`db` only)          | Before anything that may want a database                               |
| `40-nginx-page-cache.sh`             | Before `50-`, so a project's own rules come after and win              |
| `50-nginx-project-conf.sh`           | Picks up the project's own `config/nginx/*.conf`                       |
| `60-nginx-uploads-proxy.sh`          | Renders `uploads-proxy.conf.template`                                  |
| `70-nginx-image-cache.sh`            | Renders `image-cache.conf.template`                                    |
| `80-backup.sh`                       | Schedules the backup jobs                                              |
| `85-wp-cron.sh`                      | After `80-`, so the two cron features read in the order they run       |
| `90-mariadb-handover.sh` (`db` only) | Last: stops the provisioning server so supervisord starts the only one |

## Building it locally

Two stages in one Dockerfile, so name the one you want. Docker builds the
**last** stage when no target is given, and that is the variant.

```sh
docker build --target base -t foehn-wordpress docker/wordpress/
docker build --target db   -t foehn-wordpress-db docker/wordpress/
```

`--build-arg PHP_VERSION=…` overrides the base tag.

## A note for anyone editing the entrypoints

The upstream entrypoint **sources** these scripts rather than running them. So
`exit` ends the whole boot, and `set -e`/`set -u` outlive the file and change how
every later script behaves. Each script therefore wraps its body in a function
and returns. A container that stops quietly right after `-> Executing …` is this
mistake, and the CI check refuses it.

The backup jobs in `bin/` are the opposite case: cron **runs** them, so they set
`set -eu` and exit non-zero on failure, which is how a failed backup becomes a
visible failure rather than a quiet one. `bin/foehn-backup-common.sh` is sourced
by all three and is deliberately not executable. CI checks both halves of this.

## The cron heartbeat

`bin/foehn-cron` runs `wp cron event run --due-now` and nothing else. The heartbeat that `wp foehn verify --profile=production` reads, the `foehn_cron_last_run` option, is written by Føhn's own `foehn_cron_heartbeat` event, which is due on every tick. See [Verification](../../docs/guide/verification.md#the-real-cron).

How a tick ends. Only a tick that reaches WordPress can run the event and move the heartbeat:

| Case                          | Exit | Why                                                                    |
| ----------------------------- | ---- | ---------------------------------------------------------------------- |
| No WordPress in the container | `0`  | Ordinary during boot or on an image with no site yet, not an emergency |
| Database unreachable          | `0`  | The next tick will do the work                                         |
| Event execution failed        | `1`  | Worth a visible failure in the log                                     |
| Overlap `flock` not acquired  | `0`  | This tick did no work at all — the previous one is still doing it      |

A tick that ran only the heartbeat event logs nothing. A tick that ran other events logs WP-CLI's last line.
