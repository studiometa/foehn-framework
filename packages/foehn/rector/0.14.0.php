<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\Name\RenameClassRector;
use Studiometa\Foehn\Rector\V0_14_0\MoveDiscoveryConfigRector;
use Studiometa\Foehn\Rector\V0_14_0\MoveErrorsConfigRector;
use Studiometa\Foehn\Rector\V0_14_0\MoveImageConfigRector;
use Studiometa\Foehn\Rector\V0_14_0\MovePrepublishChecksConfigRector;
use Studiometa\Foehn\Rector\V0_14_0\MoveTraceConfigRector;
use Studiometa\Foehn\Rector\V0_14_0\ReplaceGetFoehnConfigRector;

/**
 * The changes of Føhn 0.14.0. Run `upgrade.php`, which includes this set, and not this
 * file alone:
 *
 *     vendor/bin/rector process --config=vendor/studiometa/foehn/rector/upgrade.php theme/
 *
 * The rules of `src/` are not in the Composer autoload of studiometa/foehn: they extend
 * Rector classes, which a production install does not have. This file loads them.
 *
 * The other breaking changes of 0.14.0 have no rule. The arguments of `new FoehnConfig()`
 * and the array of `Kernel::boot()` move to new config files, and a read on an injected
 * `FoehnConfig` needs a new constructor argument. CHANGELOG.md says how.
 */
require_once __DIR__ . '/src/V0_14_0/MoveFoehnConfigMemberRector.php';
require_once __DIR__ . '/src/V0_14_0/MoveDiscoveryConfigRector.php';
require_once __DIR__ . '/src/V0_14_0/MoveErrorsConfigRector.php';
require_once __DIR__ . '/src/V0_14_0/MoveImageConfigRector.php';
require_once __DIR__ . '/src/V0_14_0/MovePrepublishChecksConfigRector.php';
require_once __DIR__ . '/src/V0_14_0/MoveTraceConfigRector.php';
require_once __DIR__ . '/src/V0_14_0/ReplaceGetFoehnConfigRector.php';

return RectorConfig::configure()
    ->withImportNames(importShortClasses: false)
    // The values that leave `FoehnConfig`, read on a config from the container:
    // `Kernel::get(FoehnConfig::class)->recordErrors` becomes `Kernel::get(ErrorsConfig::class)->recordErrors`.
    ->withRules([
        MoveDiscoveryConfigRector::class,
        MoveErrorsConfigRector::class,
        MoveImageConfigRector::class,
        MovePrepublishChecksConfigRector::class,
        MoveTraceConfigRector::class,
        // `Kernel::getFoehnConfig()` is removed: `$kernel->getFoehnConfig()` becomes `$kernel->get(FoehnConfig::class)`.
        ReplaceGetFoehnConfigRector::class,
    ])
    // `BucketOrigin` moves from `PageCache\ServerConfig` to `Helpers`.
    ->withConfiguredRule(RenameClassRector::class, [
        'Studiometa\Foehn\PageCache\ServerConfig\BucketOrigin' => 'Studiometa\Foehn\Helpers\BucketOrigin',
    ]);
