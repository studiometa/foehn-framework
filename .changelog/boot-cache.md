### Changed

- While the discovery cache is on, the discovery locations and the `*.config.php` files are kept in `wp-content/cache/foehn/bootstrap.php`: a request no longer reads `vendor/composer/installed.json` or walks the directories, which saves about 3.4 ms per request in the benchmark
- `wp foehn discovery:clear` and `wp foehn discovery:generate` also delete this boot cache, so a `*.config.php` file added on a server with no new release is found after one of them
