### Changed

- While the discovery cache is on, the discovery locations and the `*.config.php` files are kept in `wp-content/cache/foehn/bootstrap.php`: a request no longer reads `vendor/composer/installed.json` or walks the directories, which saves about 3.4 ms per request in the benchmark
- The boot cache follows the `*.config.php` files of the project: a request checks the modification time of each directory of the project's discovery locations, so a config file that is added, renamed or deleted is found by the next request, with no `discovery:clear`
- `wp foehn discovery:clear` and `wp foehn discovery:generate` also delete this boot cache
