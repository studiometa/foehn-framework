### Changed

- The demo moves to https://foehn-demo.ikko.dev, on a Laravel Forge server: `packages/demo/config/forge/` holds its `site.json`, load balancer, Nginx rules for the bucket and deployment script. `WP_HOME`, `robots.txt` and `security.txt` use the new origin.
