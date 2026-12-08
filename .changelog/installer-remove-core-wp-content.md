### Fixed

- The installer removes `web/wp/wp-content/` (or the `wp-content/` of the `wp-dir` you set) on each `composer install` and `composer update`. `johnpbloch/wordpress` puts Akismet, Hello Dolly and the Twenty themes there, and the web server served them. WordPress does not read this directory, because `WP_CONTENT_DIR` is `web/wp-content/`, which the installer does not touch. You can remove the `rm -rf ./web/wp/wp-content` command from the `post-install-cmd` and `post-update-cmd` scripts of your `composer.json`.
