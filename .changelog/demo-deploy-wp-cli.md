### Fixed

- The deploy script of the demo ran `php vendor/bin/wp`. This file is a shell script, so PHP printed it and reported a success: no migration, translation, cache or verification step ran. It now runs `vendor/bin/wp` directly, with the PHP of the site in `WP_CLI_PHP`. The scheduled job of `site.json` had the same command.
