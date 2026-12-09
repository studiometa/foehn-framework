### Changed

- The runtime image has no WP-CLI of its own: `wp` runs the WP-CLI of the project, `/app/vendor/bin/wp`, which the project requires with Composer (`wp-cli/wp-cli-bundle`). In a container with no `vendor/bin/wp`, `wp` says so and exits with status `127`, and the page cache rules and the cron job do nothing.
- `wp foehn verify --profile=updates` does not count the diagnostics that WP-CLI raises itself when WP-CLI is a Composer dependency (`vendor/wp-cli/`), as it already did for the WP-CLI Phar.
