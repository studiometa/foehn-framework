### Fixed

- The must-use plugin loader loads nothing before WordPress is installed, so a plugin that creates its own tables, such as Action Scheduler, no longer stops `wp core install`
