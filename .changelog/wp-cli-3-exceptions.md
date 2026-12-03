### Fixed

- `wp foehn errors` records again the `Exception` that a WP-CLI command throws, the callbacks of `wp cron event run` included. WP-CLI 3 catches it and prints `Error: <class>: <message>`, so PHP's exception handler did not see it. Føhn now reads it from the WP-CLI logger. The debug log still has no entry for it
