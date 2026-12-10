<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

/**
 * The one entry point to upgrade a project to the installed version of Føhn:
 *
 *     composer require --dev rector/rector
 *     vendor/bin/rector process --config=vendor/studiometa/foehn/rector/upgrade.php theme/
 *
 * It includes the set of each release that has one, from the oldest. A set changes only
 * code from before its release, so the sets of the versions that the project already
 * has change nothing, and the project does not need to know its old version.
 */
return RectorConfig::configure()->withSets([
    __DIR__ . '/0.14.0.php',
    __DIR__ . '/0.15.0.php',
]);
