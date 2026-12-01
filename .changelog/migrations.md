### Added

- Release migrations. A class that implements `Studiometa\Foehn\Contracts\MigratesUp` has a `$name` (`Y-m-d_snake_name`) and `up()`, and changes the data of a site once: a renamed meta key, a moved option, an index to build again. Discovery finds it in `app/Migrations/` with no attribute. `up()` must be idempotent.
- `wp foehn migrate` runs the migrations that have not run on the site, in natural order of their name, and records each one in the `foehn_migrations` option. It stops with exit status 1 at the first migration that fails, when two migrations have the same name, and while another run holds the lock. `--dry-run` lists the pending migrations. In production, it needs `--force`. Add `wp foehn migrate --force` to the release step of each deploy, before `wp foehn verify --profile=production`: the runtime image does not run migrations when a container starts.
- `wp foehn migrate:status` lists each migration as run, with the time, or pending, and the recorded names that no class has.
- `wp foehn make:migration <name>` writes `app/Migrations/<Name>.php`, with the date of today in the name.
- `wp foehn verify --profile=production` has a `migrations-pending` check, which fails while a migration has not run on the site.
- `wp foehn inspect migrations` lists the migrations with their state, and `wp foehn inspect problems` reports two migrations with the same name.
- The starter has an empty `theme/app/Migrations/` directory, and its README gives the release step. The demo brings a site seeded by an earlier release to its French translation in the migration `2026-12-01_add_french_translation`, and its deploy runs `wp foehn migrate --force`. The Fly entrypoint of the demo seeds only an empty volume, and no longer seeds a volume again when the seeders change.
