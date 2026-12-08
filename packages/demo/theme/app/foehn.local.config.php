<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\FoehnConfig;

/**
 * Føhn in the `local` environment: ddev and CI.
 *
 * A file for one environment replaces the FoehnConfig of foehn.config.php, so it keeps
 * the shared hooks. `debug` raises a PHP warning for each class that discovery skips.
 * The other configs have their own files: errors.local.config.php and
 * trace.local.config.php turn on what `wp foehn errors` and `wp foehn trace` read.
 */

/** @var FoehnConfig $shared */
$shared = require __DIR__ . '/foehn.config.php';

return new FoehnConfig(debug: true, hooks: $shared->hooks);
