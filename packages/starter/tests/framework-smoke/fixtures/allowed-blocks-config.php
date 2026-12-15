<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\AllowedBlocksConfig;

// The config file that `AllowedBlocksTest` copies to
// `theme/app/allowed-blocks.local.config.php`. Not named `*.config.php` here, so no
// config loader reads it in place.
return new AllowedBlocksConfig(
    blocks: ['core/paragraph', 'core/heading'],
    postTypes: ['page' => ['core/*']],
    templates: ['templates/smoke-landing' => ['core/paragraph']],
);
