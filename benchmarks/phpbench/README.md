# PHPBench micro benchmarks

Two parts of Føhn, measured in one process with PHPBench: discovery (a scan against a restore from the cache) and Twig rendering (one shared environment against a new environment for each render).

## Run it

```sh
benchmarks/phpbench/run.sh                       # every benchmark
benchmarks/phpbench/run.sh --filter=TwigBench    # the arguments go to `phpbench run`
PHPBENCH_CPUS=4-7 benchmarks/phpbench/run.sh     # other CPUs (default 0-3)
benchmarks/phpbench/run.sh --exec sh             # a shell on the installed sites, no benchmark
```

The results go to `benchmarks/results/phpbench/`: `phpbench.xml` (the PHPBench dump), `results.json` and `results.md`. Times are per revolution. Run it on a quiet machine: the target is a relative standard deviation under 2%. If a subject stays above, `--retry-threshold=2` makes PHPBench run its iterations again until they are within 2% of the mode. A full run takes about 15 minutes.

## What runs

- The runtime image of `docker/wordpress/` (target `db`, PHP 8.5, MariaDB in the container), tagged `foehn-phpbench-runtime:local`. No Xdebug. OPcache on for the CLI, with the production settings of the HTTP benchmark (`benchmarks/php/zz-bench-opcache.ini`) and `docker/zz-phpbench.ini`. `container.sh` stops if Xdebug is loaded or OPcache is off.
- The starter and the demo, each installed as its own project with `composer install --no-dev --optimize-autoloader`. The Føhn packages come from this repository (path repositories with copies, not symlinks). The first build writes `locks/starter.lock` and `locks/demo.lock`, and the next builds use them.
- PHPBench in its own project (`composer.json`, `composer.lock`). Its autoloader is never loaded in a benchmark process.
- At each run, the container installs WordPress twice: the starter with the content of the HTTP benchmark (`benchmarks/wp/seed.php`, 50 posts), and the demo with its plugins active. The database goes with the container.
- `docker/check.php` checks, before the benchmark, that a scan, a restore and the kernel of the site find the same items. It prints the locations and the item count for each discovery.

Each benchmark file loads WordPress for its project in the global scope (`load-wordpress.php`), and the theme's `functions.php` boots the kernel, as in production. PHPBench runs each iteration in a new process.

## Discovery (`DiscoveryStarterBench`, `DiscoveryDemoBench`)

One revolution is the discovery of one request: `DiscoveryRunner::getDiscoveries()`, in a new container, with a new `DiscoveryLocations` (installed.json read again) and a new fingerprint (composer.lock hashed again). The configs are built once, as the kernel does at boot.

- `benchScan`: no cache (`DiscoveryCacheStrategy::NONE`): Tempest's two passes over each location.
- `benchRestore`: cache `full`, written in `setUp()`: the PhpFilesAdapter files, read from OPcache.
- `benchLocations`: `DiscoveryLocations::all()` alone, the part of both that does not depend on the cache.

The garbage collector is on (PHPBench turns it off; a request has it on).

Not measured: `apply()` (the registration with WordPress, the same work after a scan and after a restore), the rest of the kernel boot, and the loading of the classes. Every class is loaded before the first revolution; a PHP-FPM request loads them from OPcache.

## Twig (`TwigBench`)

One revolution is one request that renders `components/card-post.twig` of the starter 1, 10 or 50 times, with 1, 10 or 50 posts of the site, through Føhn's view engine. The compiled Twig cache is on (`WP_ENVIRONMENT_TYPE=production`). `new per render` is Timber's default. `shared` adds the `timber/twig/environment/shared` filter, as `TimberConfig(shareTwigEnvironment: true)` does. Each revolution drops the shared environment first, so the shared case builds one environment per revolution. The garbage collector is on, as in a request.
