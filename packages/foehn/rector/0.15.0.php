<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Studiometa\Foehn\Rector\V0_15_0\RemoveBlockTemplateArgumentRector;

/**
 * The changes of Føhn 0.15.0. Run `upgrade.php`, which includes this set, and not this
 * file alone:
 *
 *     vendor/bin/rector process --config=vendor/studiometa/foehn/rector/upgrade.php theme/
 *
 * The rules of `src/` are not in the Composer autoload of studiometa/foehn: they extend
 * Rector classes, which a production install does not have. This file loads them.
 */
require_once __DIR__ . '/src/V0_15_0/RemoveBlockTemplateArgumentRector.php';

return RectorConfig::configure()
    // The `template` argument of `#[AsBlock]` and `#[AsAcfBlock]` is removed.
    ->withRules([
        RemoveBlockTemplateArgumentRector::class,
    ]);
