### Added

- `wp foehn deploy` runs the Føhn steps of a deploy in order: `salts:generate --yes`, `wp core update-db`, `migrate --force`, `discovery:clear`, `cache:clear`, `cache:warm --sync` (with `--warm`) and `verify --profile=<profile>` (`production` in production by default). It stops at the first step that fails, with its exit status, runs in production without `--force`, and `--dry-run` lists the steps. A deploy script can replace these commands with `wp foehn deploy`, inside its `wp core is-installed` check.
